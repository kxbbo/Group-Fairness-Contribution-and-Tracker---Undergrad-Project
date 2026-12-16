"""
FairShare AI/ML Rating Integrity Microservice (Feature 17 - Member 4)
-------------------------------------------------------------------
Sprint 2: Rule-based rating integrity engine built with FastAPI + NumPy/Pandas.
Sprint 3 Extension: Will layer Scikit-Learn IsolationForest anomaly detection
onto the exact same `/check-ratings` contract without breaking Laravel integration.

Run locally:
    cd ai_service
    uvicorn main:app --host 127.0.0.1 --port 8001 --reload
"""

from __future__ import annotations

from collections import defaultdict
from typing import Any, Dict, List, Optional

import numpy as np
from fastapi import FastAPI
from pydantic import BaseModel, Field

app = FastAPI(
    title="FairShare AI Rating Integrity Service",
    description="Analyzes peer evaluation matrices to flag uniform scoring, reciprocal inflation, and extreme outliers (F17).",
    version="1.0.0-sprint2",
)


class RatingEntry(BaseModel):
    rater_id: int
    ratee_id: int
    team_id: Optional[int] = None
    effort: int = Field(..., ge=1, le=5)
    reliability: int = Field(..., ge=1, le=5)
    communication: int = Field(..., ge=1, le=5)
    quality: int = Field(..., ge=1, le=5)

    @property
    def mean_score(self) -> float:
        return (self.effort + self.reliability + self.communication + self.quality) / 4.0


class CheckRatingsRequest(BaseModel):
    round_id: int
    ratings: List[RatingEntry]


class FlagResult(BaseModel):
    round_id: int
    rater_id: int
    flag_type: str  # uniform_scoring | reciprocal_inflation | extreme_outlier | ml_anomaly
    anomaly_score: float
    severity: str   # low | medium | high
    flag_details: Dict[str, Any]


class CheckRatingsResponse(BaseModel):
    round_id: int
    engine: str
    raters_analyzed: int
    ratings_analyzed: int
    flags: List[FlagResult]


def analyze_ratings_rule_based(round_id: int, ratings: List[RatingEntry]) -> List[FlagResult]:
    """Run SRS F17 rule-based integrity checks across all submitted ratings in a round."""
    if not ratings:
        return []

    flags: List[FlagResult] = []
    seen_flag_keys: set[tuple[int, str]] = set()

    def add_flag(
        rater_id: int,
        flag_type: str,
        anomaly_score: float,
        severity: str,
        details: Dict[str, Any],
    ) -> None:
        key = (rater_id, flag_type)
        if key in seen_flag_keys:
            return
        seen_flag_keys.add(key)
        flags.append(
            FlagResult(
                round_id=round_id,
                rater_id=rater_id,
                flag_type=flag_type,
                anomaly_score=round(anomaly_score, 4),
                severity=severity,
                flag_details=details,
            )
        )

    # Group ratings by rater and by ratee
    by_rater: Dict[int, List[RatingEntry]] = defaultdict(list)
    by_ratee: Dict[int, List[RatingEntry]] = defaultdict(list)
    pair_scores: Dict[tuple[int, int], float] = {}

    for r in ratings:
        if r.rater_id == r.ratee_id:
            continue
        by_rater[r.rater_id].append(r)
        by_ratee[r.ratee_id].append(r)
        pair_scores[(r.rater_id, r.ratee_id)] = r.mean_score

    # ------------------------------------------------------------------
    # Rule 1: Uniform Scoring (zero variance / all-identical scores)
    # ------------------------------------------------------------------
    uniform_raters: set[int] = set()
    for rater_id, rater_entries in by_rater.items():
        all_criteria_scores: List[int] = []
        for entry in rater_entries:
            all_criteria_scores.extend([
                entry.effort,
                entry.reliability,
                entry.communication,
                entry.quality,
            ])

        if len(all_criteria_scores) >= 4:
            arr = np.array(all_criteria_scores, dtype=float)
            variance = float(np.var(arr))
            unique_vals = set(all_criteria_scores)

            if len(unique_vals) == 1:
                uniform_raters.add(rater_id)
                constant_val = int(all_criteria_scores[0])
                is_extreme_constant = constant_val in (1, 5)
                severity = "high" if is_extreme_constant else "medium"
                anomaly_score = 0.9000 if is_extreme_constant else 0.7500

                add_flag(
                    rater_id=rater_id,
                    flag_type="uniform_scoring",
                    anomaly_score=anomaly_score,
                    severity=severity,
                    details={
                        "rule": "uniform_scoring",
                        "score_variance": round(variance, 4),
                        "rater_mean": float(np.mean(arr)),
                        "uniform_value": constant_val,
                        "teammates_rated": len(rater_entries),
                        "reason": (
                            f"All {len(all_criteria_scores)} criterion scores submitted by this rater "
                            f"are identical ({constant_val}/5, zero variance)."
                        ),
                    },
                )

    # ------------------------------------------------------------------
    # Rule 2: Reciprocal Inflation (mutual high ratings >= 4.5 deviating from peers or cliques)
    # Skip lazy all-uniform raters so they aren't misclassified as selective partner collusion.
    # ------------------------------------------------------------------
    reciprocal_raters: set[int] = set()
    checked_pairs: set[tuple[int, int]] = set()
    for (rater_a, rater_b), score_a_to_b in pair_scores.items():
        if rater_a >= rater_b or (rater_a, rater_b) in checked_pairs:
            continue
        if (rater_b, rater_a) not in pair_scores:
            continue
        if rater_a in uniform_raters or rater_b in uniform_raters:
            continue

        checked_pairs.add((rater_a, rater_b))
        score_b_to_a = pair_scores[(rater_b, rater_a)]

        if score_a_to_b >= 4.5 and score_b_to_a >= 4.5:
            # Peer consensus for B excluding A, and for A excluding B
            others_for_b = [e.mean_score for e in by_ratee[rater_b] if e.rater_id != rater_a]
            others_for_a = [e.mean_score for e in by_ratee[rater_a] if e.rater_id != rater_b]

            b_peer_mean = float(np.mean(others_for_b)) if others_for_b else score_a_to_b
            a_peer_mean = float(np.mean(others_for_a)) if others_for_a else score_b_to_a

            gap_b = score_a_to_b - b_peer_mean
            gap_a = score_b_to_a - a_peer_mean

            # Also check if A and B gave significantly lower ratings to everyone else (clique behavior)
            a_to_others = [e.mean_score for e in by_rater[rater_a] if e.ratee_id != rater_b]
            b_to_others = [e.mean_score for e in by_rater[rater_b] if e.ratee_id != rater_a]
            a_clique_gap = (score_a_to_b - float(np.mean(a_to_others))) if a_to_others else 0.0
            b_clique_gap = (score_b_to_a - float(np.mean(b_to_others))) if b_to_others else 0.0

            has_peer_inflation = (
                bool(others_for_b)
                and bool(others_for_a)
                and gap_a >= 0.75
                and gap_b >= 0.75
            )
            has_clique_inflation = (
                bool(a_to_others)
                and bool(b_to_others)
                and a_clique_gap >= 1.25
                and b_clique_gap >= 1.25
            )

            if has_peer_inflation or has_clique_inflation:
                reciprocal_raters.update([rater_a, rater_b])
                avg_gap = max((gap_a + gap_b) / 2.0, (a_clique_gap + b_clique_gap) / 2.0)
                anomaly_score = min(0.9900, 0.7000 + (avg_gap * 0.12))
                severity = "high" if avg_gap >= 1.25 else "medium"

                for member_id, partner_id, given_score, partner_peer_mean in [
                    (rater_a, rater_b, score_a_to_b, b_peer_mean),
                    (rater_b, rater_a, score_b_to_a, a_peer_mean),
                ]:
                    add_flag(
                        rater_id=member_id,
                        flag_type="reciprocal_inflation",
                        anomaly_score=anomaly_score,
                        severity=severity,
                        details={
                            "rule": "reciprocal_inflation",
                            "partner_id": partner_id,
                            "given_mean": round(given_score, 2),
                            "other_peers_mean": round(partner_peer_mean, 2),
                            "inflation_gap": round(avg_gap, 2),
                            "reason": (
                                f"Mutual high rating pair detected ({score_a_to_b:.2f} / {score_b_to_a:.2f}) "
                                f"exceeding other teammates' consensus by {avg_gap:.2f} points."
                            ),
                        },
                    )

    # ------------------------------------------------------------------
    # Rule 3: Extreme Outlier vs. Clean Team Consensus (deviation >= 1.5)
    # Use uncompromised peer raters when available so spammers do not frame honest raters.
    # ------------------------------------------------------------------
    compromised_raters = uniform_raters | reciprocal_raters
    rater_outlier_events: Dict[int, List[Dict[str, Any]]] = defaultdict(list)
    for entry in ratings:
        if entry.rater_id == entry.ratee_id:
            continue
        other_scores = [
            e.mean_score
            for e in by_ratee[entry.ratee_id]
            if e.rater_id != entry.rater_id and e.rater_id not in compromised_raters
        ]
        if len(other_scores) < 2:
            continue

        peer_mean = float(np.mean(other_scores))
        diff = entry.mean_score - peer_mean
        abs_diff = abs(diff)

        if abs_diff >= 1.5:
            direction = "inflation" if diff > 0 else "deflation"
            rater_outlier_events[entry.rater_id].append({
                "ratee_id": entry.ratee_id,
                "given_mean": round(entry.mean_score, 2),
                "peer_consensus_mean": round(peer_mean, 2),
                "deviation": round(abs_diff, 2),
                "direction": direction,
            })

    for rater_id, events in rater_outlier_events.items():
        max_dev = max(ev["deviation"] for ev in events)
        severity = "high" if max_dev >= 2.0 else "medium"
        anomaly_score = min(0.9800, 0.6500 + (max_dev - 1.5) * 0.15)
        add_flag(
            rater_id=rater_id,
            flag_type="extreme_outlier",
            anomaly_score=anomaly_score,
            severity=severity,
            details={
                "rule": "extreme_outlier",
                "max_deviation": round(max_dev, 2),
                "outlier_count": len(events),
                "events": events,
                "reason": (
                    f"Submitted score(s) deviated by {max_dev:.2f} points from the rest "
                    f"of the team's consensus (>= 1.50 threshold)."
                ),
            },
        )

    return flags


@app.get("/health")
def health_check() -> Dict[str, Any]:
    return {
        "status": "ok",
        "service": "fairshare-ai",
        "mode": "rule_based_sprint2",
        "features": ["F17_rating_integrity_rules"],
    }


@app.post("/check-ratings", response_model=CheckRatingsResponse)
def check_ratings(payload: CheckRatingsRequest) -> CheckRatingsResponse:
    flags = analyze_ratings_rule_based(payload.round_id, payload.ratings)
    unique_raters = {r.rater_id for r in payload.ratings if r.rater_id != r.ratee_id}
    return CheckRatingsResponse(
        round_id=payload.round_id,
        engine="python_fastapi_rule_based",
        raters_analyzed=len(unique_raters),
        ratings_analyzed=len(payload.ratings),
        flags=flags,
    )
