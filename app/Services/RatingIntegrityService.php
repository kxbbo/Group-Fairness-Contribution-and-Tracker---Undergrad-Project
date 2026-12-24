<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\PeerRating;
use App\Models\PeerRound;
use App\Models\RatingFlag;

/**
 * F17: AI Rating Integrity Check (Python FastAPI client + PHP Rule-Based Fallback)
 *
 * Calls the external Python FastAPI service (`/check-ratings`) when a round closes
 * or is audited. If the Python service is offline or unreachable, runs equivalent
 * deterministic integrity rules directly in PHP so grading workflows never fail.
 */
class RatingIntegrityService
{
    private string $serviceUrl;

    /** @var callable|null */
    private $httpClient;

    public function __construct(?string $serviceUrl = null, ?callable $httpClient = null)
    {
        $base = $serviceUrl ?? (string) env('AI_SERVICE_URL', 'http://127.0.0.1:8001');
        $this->serviceUrl = rtrim($base, '/');
        $this->httpClient = $httpClient;
    }

    /**
     * Analyze all peer ratings in a round via Python AI service (with automatic PHP fallback)
     * and persist detected flags into `rating_flags`.
     *
     * @return array{source: string, flags_count: int, flags: array<int, RatingFlag>, raters_analyzed: int, ratings_analyzed: int, error: ?string}
     */
    public function analyzeRound(PeerRound $round, ?int $actorId = null): array
    {
        $ratings = PeerRating::where('round_id', '=', (int) $round->id)->get();

        $payloadRatings = [];
        $raterIds = [];
        foreach ($ratings as $r) {
            if ((int) $r->rater_id === (int) $r->ratee_id) {
                continue;
            }
            $raterIds[(int) $r->rater_id] = true;
            $payloadRatings[] = [
                'rater_id' => (int) $r->rater_id,
                'ratee_id' => (int) $r->ratee_id,
                'effort' => (int) $r->effort,
                'reliability' => (int) $r->reliability,
                'communication' => (int) $r->communication,
                'quality' => (int) $r->quality,
            ];
        }

        // Clear prior unreviewed/stale flags for this round before saving fresh scan results
        RatingFlag::where('round_id', '=', (int) $round->id)->delete();

        if (empty($payloadRatings)) {
            $this->logCheck((int) $round->id, 'no_ratings', 0, $actorId);
            return [
                'source' => 'no_ratings',
                'flags_count' => 0,
                'flags' => [],
                'raters_analyzed' => 0,
                'ratings_analyzed' => 0,
                'error' => null,
            ];
        }

        $requestBody = [
            'round_id' => (int) $round->id,
            'ratings' => $payloadRatings,
        ];

        $remoteError = null;
        $rawFlags = null;
        $source = 'python_service';
        $engine = 'python_fastapi_rule_based';
        $mlModel = null;

        $remoteResult = $this->callPythonService($requestBody);
        if ($remoteResult['ok']) {
            $rawFlags = $remoteResult['flags'];
            $engine = $remoteResult['engine'] ?? 'python_fastapi_rule_based';
            $mlModel = $remoteResult['ml_model'] ?? null;
        } else {
            $source = 'php_fallback';
            $engine = 'php_rule_based';
            $remoteError = $remoteResult['error'];
            $rawFlags = $this->runRuleBasedFallback((int) $round->id, $payloadRatings);
        }

        $savedFlags = [];
        foreach ($rawFlags as $flagData) {
            $savedFlags[] = RatingFlag::create([
                'round_id' => (int) $round->id,
                'rater_id' => (int) $flagData['rater_id'],
                'flag_type' => (string) $flagData['flag_type'],
                'anomaly_score' => isset($flagData['anomaly_score']) ? round((float) $flagData['anomaly_score'], 4) : 0.7500,
                'severity' => (string) ($flagData['severity'] ?? RatingFlag::SEVERITY_MEDIUM),
                'flag_details' => $flagData['flag_details'] ?? [],
                'is_reviewed' => false,
            ]);
        }

        $this->logCheck((int) $round->id, $source, count($savedFlags), $actorId, $remoteError, $engine);

        return [
            'source' => $source,
            'engine' => $engine,
            'ml_model' => $mlModel,
            'flags_count' => count($savedFlags),
            'flags' => $savedFlags,
            'raters_analyzed' => count($raterIds),
            'ratings_analyzed' => count($payloadRatings),
            'error' => $remoteError,
        ];
    }

    /**
     * Send the rating matrix to the Python FastAPI `/check-ratings` endpoint.
     *
     * @param array<string, mixed> $payload
     * @return array{ok: bool, flags: array<int, array<string, mixed>>, error: ?string}
     */
    public function callPythonService(array $payload): array
    {
        $endpoint = $this->serviceUrl . '/check-ratings';
        $jsonPayload = json_encode($payload);
        if ($jsonPayload === false) {
            return ['ok' => false, 'flags' => [], 'error' => 'Failed to encode ratings payload as JSON.'];
        }

        try {
            if ($this->httpClient !== null) {
                $response = call_user_func($this->httpClient, $endpoint, $jsonPayload);
            } else {
                $response = $this->performCurlPost($endpoint, $jsonPayload);
            }
        } catch (\Throwable $e) {
            return ['ok' => false, 'flags' => [], 'error' => $e->getMessage()];
        }

        if (!($response['ok'] ?? false) || (int) ($response['status'] ?? 0) !== 200) {
            return [
                'ok' => false,
                'flags' => [],
                'error' => $response['error'] ?? ('HTTP ' . ($response['status'] ?? 'error')),
            ];
        }

        $decoded = json_decode((string) ($response['body'] ?? ''), true);
        if (!is_array($decoded) || !isset($decoded['flags']) || !is_array($decoded['flags'])) {
            return ['ok' => false, 'flags' => [], 'error' => 'Invalid JSON structure from Python AI service.'];
        }

        return [
            'ok' => true,
            'flags' => $decoded['flags'],
            'engine' => (string) ($decoded['engine'] ?? 'python_fastapi_rule_based'),
            'ml_model' => $decoded['ml_model'] ?? null,
            'error' => null,
        ];
    }

    /**
     * Native PHP Rule-Based Fallback (mirrors ai_service/main.py rules exactly).
     * Guarantees SRS F17 acceptance criteria pass even when Python service is offline.
     *
     * @param array<int, array<string, int>> $ratings
     * @return array<int, array<string, mixed>>
     */
    public function runRuleBasedFallback(int $roundId, array $ratings): array
    {
        if (empty($ratings)) {
            return [];
        }

        $flags = [];
        $seen = [];

        $addFlag = function (
            int $raterId,
            string $flagType,
            float $anomalyScore,
            string $severity,
            array $details
        ) use (&$flags, &$seen, $roundId): void {
            $key = $raterId . '|' . $flagType;
            if (isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;
            $flags[] = [
                'round_id' => $roundId,
                'rater_id' => $raterId,
                'flag_type' => $flagType,
                'anomaly_score' => round($anomalyScore, 4),
                'severity' => $severity,
                'flag_details' => array_merge($details, ['fallback_engine' => true]),
            ];
        };

        $byRater = [];
        $byRatee = [];
        $pairScores = [];

        foreach ($ratings as $entry) {
            $raterId = (int) $entry['rater_id'];
            $rateeId = (int) $entry['ratee_id'];
            if ($raterId === $rateeId) {
                continue;
            }

            $mean = (
                (int) $entry['effort']
                + (int) $entry['reliability']
                + (int) $entry['communication']
                + (int) $entry['quality']
            ) / 4.0;

            $entry['mean_score'] = $mean;
            $byRater[$raterId][] = $entry;
            $byRatee[$rateeId][] = $entry;
            $pairScores[$raterId][$rateeId] = $mean;
        }

        // Rule 1: Uniform Scoring (all criterion scores identical, variance == 0)
        $uniformRaters = [];
        foreach ($byRater as $raterId => $entries) {
            $allScores = [];
            foreach ($entries as $e) {
                $allScores[] = (int) $e['effort'];
                $allScores[] = (int) $e['reliability'];
                $allScores[] = (int) $e['communication'];
                $allScores[] = (int) $e['quality'];
            }

            if (count($allScores) >= 4) {
                $unique = array_values(array_unique($allScores));
                if (count($unique) === 1) {
                    $uniformRaters[$raterId] = true;
                    $constantVal = (int) $unique[0];
                    $isExtreme = ($constantVal === 1 || $constantVal === 5);
                    $severity = $isExtreme ? RatingFlag::SEVERITY_HIGH : RatingFlag::SEVERITY_MEDIUM;
                    $anomalyScore = $isExtreme ? 0.9000 : 0.7500;

                    $addFlag($raterId, RatingFlag::TYPE_UNIFORM, $anomalyScore, $severity, [
                        'rule' => 'uniform_scoring',
                        'score_variance' => 0.0,
                        'rater_mean' => (float) $constantVal,
                        'uniform_value' => $constantVal,
                        'teammates_rated' => count($entries),
                        'reason' => 'All ' . count($allScores) . " criterion scores submitted by this rater are identical ({$constantVal}/5, zero variance).",
                    ]);
                }
            }
        }

        // Rule 2: Reciprocal Inflation (mutual >= 4.5 exceeding peer consensus or clique bias)
        $reciprocalRaters = [];
        foreach ($pairScores as $raterA => $targets) {
            foreach ($targets as $raterB => $scoreAToB) {
                if ($raterA >= $raterB || !isset($pairScores[$raterB][$raterA])) {
                    continue;
                }
                if (isset($uniformRaters[$raterA]) || isset($uniformRaters[$raterB])) {
                    continue;
                }

                $scoreBToA = $pairScores[$raterB][$raterA];
                if ($scoreAToB < 4.5 || $scoreBToA < 4.5) {
                    continue;
                }

                $othersForB = [];
                foreach ($byRatee[$raterB] ?? [] as $e) {
                    if ((int) $e['rater_id'] !== (int) $raterA) {
                        $othersForB[] = (float) $e['mean_score'];
                    }
                }
                $othersForA = [];
                foreach ($byRatee[$raterA] ?? [] as $e) {
                    if ((int) $e['rater_id'] !== (int) $raterB) {
                        $othersForA[] = (float) $e['mean_score'];
                    }
                }

                $bPeerMean = !empty($othersForB) ? array_sum($othersForB) / count($othersForB) : $scoreAToB;
                $aPeerMean = !empty($othersForA) ? array_sum($othersForA) / count($othersForA) : $scoreBToA;

                $gapB = $scoreAToB - $bPeerMean;
                $gapA = $scoreBToA - $aPeerMean;

                $aToOthers = [];
                foreach ($byRater[$raterA] ?? [] as $e) {
                    if ((int) $e['ratee_id'] !== (int) $raterB) {
                        $aToOthers[] = (float) $e['mean_score'];
                    }
                }
                $bToOthers = [];
                foreach ($byRater[$raterB] ?? [] as $e) {
                    if ((int) $e['ratee_id'] !== (int) $raterA) {
                        $bToOthers[] = (float) $e['mean_score'];
                    }
                }

                $aCliqueGap = !empty($aToOthers) ? ($scoreAToB - (array_sum($aToOthers) / count($aToOthers))) : 0.0;
                $bCliqueGap = !empty($bToOthers) ? ($scoreBToA - (array_sum($bToOthers) / count($bToOthers))) : 0.0;

                $hasPeerInflation = !empty($othersForA) && !empty($othersForB) && $gapA >= 0.75 && $gapB >= 0.75;
                $hasCliqueInflation = !empty($aToOthers) && !empty($bToOthers) && $aCliqueGap >= 1.25 && $bCliqueGap >= 1.25;

                if ($hasPeerInflation || $hasCliqueInflation) {
                    $reciprocalRaters[$raterA] = true;
                    $reciprocalRaters[$raterB] = true;
                    $avgGap = max(($gapA + $gapB) / 2.0, ($aCliqueGap + $bCliqueGap) / 2.0);
                    $anomalyScore = min(0.9900, 0.7000 + ($avgGap * 0.12));
                    $severity = $avgGap >= 1.25 ? RatingFlag::SEVERITY_HIGH : RatingFlag::SEVERITY_MEDIUM;

                    foreach ([
                        [$raterA, $raterB, $scoreAToB, $bPeerMean],
                        [$raterB, $raterA, $scoreBToA, $aPeerMean],
                    ] as [$memberId, $partnerId, $givenScore, $partnerPeerMean]) {
                        $addFlag($memberId, RatingFlag::TYPE_RECIPROCAL, $anomalyScore, $severity, [
                            'rule' => 'reciprocal_inflation',
                            'partner_id' => $partnerId,
                            'given_mean' => round($givenScore, 2),
                            'other_peers_mean' => round($partnerPeerMean, 2),
                            'inflation_gap' => round($avgGap, 2),
                            'reason' => sprintf(
                                'Mutual high rating pair detected (%.2f / %.2f) exceeding other teammates\' consensus by %.2f points.',
                                $scoreAToB,
                                $scoreBToA,
                                $avgGap
                            ),
                        ]);
                    }
                }
            }
        }

        // Rule 3: Extreme Outlier vs Clean Team Consensus (deviation >= 1.5)
        $compromisedRaters = $uniformRaters + $reciprocalRaters;
        $outlierEvents = [];
        foreach ($ratings as $entry) {
            $raterId = (int) $entry['rater_id'];
            $rateeId = (int) $entry['ratee_id'];
            if ($raterId === $rateeId) {
                continue;
            }

            $entryMean = (
                (int) $entry['effort']
                + (int) $entry['reliability']
                + (int) $entry['communication']
                + (int) $entry['quality']
            ) / 4.0;

            $others = [];
            foreach ($byRatee[$rateeId] ?? [] as $other) {
                $otherRaterId = (int) $other['rater_id'];
                if ($otherRaterId !== $raterId && !isset($compromisedRaters[$otherRaterId])) {
                    $others[] = (float) $other['mean_score'];
                }
            }
            if (count($others) < 2) {
                continue;
            }

            $peerMean = array_sum($others) / count($others);
            $diff = $entryMean - $peerMean;
            $absDiff = abs($diff);

            if ($absDiff >= 1.5) {
                $outlierEvents[$raterId][] = [
                    'ratee_id' => $rateeId,
                    'given_mean' => round($entryMean, 2),
                    'peer_consensus_mean' => round($peerMean, 2),
                    'deviation' => round($absDiff, 2),
                    'direction' => $diff > 0 ? 'inflation' : 'deflation',
                ];
            }
        }

        foreach ($outlierEvents as $raterId => $events) {
            $maxDev = 0.0;
            foreach ($events as $ev) {
                if ($ev['deviation'] > $maxDev) {
                    $maxDev = (float) $ev['deviation'];
                }
            }
            $severity = $maxDev >= 2.0 ? RatingFlag::SEVERITY_HIGH : RatingFlag::SEVERITY_MEDIUM;
            $anomalyScore = min(0.9800, 0.6500 + ($maxDev - 1.5) * 0.15);

            $addFlag((int) $raterId, RatingFlag::TYPE_OUTLIER, $anomalyScore, $severity, [
                'rule' => 'extreme_outlier',
                'max_deviation' => round($maxDev, 2),
                'outlier_count' => count($events),
                'events' => $events,
                'reason' => sprintf(
                    'Submitted score(s) deviated by %.2f points from the rest of the team\'s consensus (>= 1.50 threshold).',
                    $maxDev
                ),
            ]);
        }

        return $flags;
    }

    /**
     * Perform a fast HTTP POST with 2s connect timeout so fallback triggers promptly if Python is down.
     *
     * @return array{ok: bool, status: int, body: string, error: ?string}
     */
    protected function performCurlPost(string $url, string $jsonBody): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $jsonBody,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Accept: application/json',
                ],
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT => 4,
            ]);

            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            curl_close($ch);

            if ($body === false) {
                return ['ok' => false, 'status' => 0, 'body' => '', 'error' => $curlErr ?: 'cURL request failed'];
            }

            return ['ok' => true, 'status' => $status, 'body' => (string) $body, 'error' => null];
        }

        // Secondary stream fallback if ext-curl is disabled
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
                'content' => $jsonBody,
                'timeout' => 3,
                'ignore_errors' => true,
            ],
        ]);
        $body = @file_get_contents($url, false, $context);
        if ($body === false) {
            return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'HTTP stream connection failed'];
        }

        $status = 200;
        if (isset($http_response_header[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m)) {
            $status = (int) $m[1];
        }

        return ['ok' => true, 'status' => $status, 'body' => (string) $body, 'error' => null];
    }

    private function logCheck(int $roundId, string $source, int $flagsCount, ?int $actorId, ?string $error = null, ?string $engine = null): void
    {
        try {
            AuditLog::create([
                'actor_id' => $actorId,
                'action' => 'rating_integrity_checked',
                'entity_type' => 'PeerRound',
                'entity_id' => $roundId,
                'old_values' => null,
                'new_values' => json_encode([
                    'source' => $source,
                    'engine' => $engine ?? $source,
                    'flags_count' => $flagsCount,
                    'fallback_triggered' => $source === 'php_fallback',
                    'error' => $error,
                ]),
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
            ]);
        } catch (\Throwable $e) {
            // Do not fail round integrity checks if audit logging is unavailable in minimal test schemas
        }
    }
}
