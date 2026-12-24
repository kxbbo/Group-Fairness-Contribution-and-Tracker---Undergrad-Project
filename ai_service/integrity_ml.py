"""
FairShare F17 ML Engine: Scikit-Learn Isolation Forest for Peer Rating Integrity.

Generates a deterministic synthetic training dataset modeling honest student
peer-evaluation behavior across 6 engineered rater features, fits a StandardScaler
+ IsolationForest pipeline, and scores live evaluation rounds cleanly.
"""

from __future__ import annotations

from collections import defaultdict
from typing import Any, Dict, List, Tuple

import numpy as np
from sklearn.ensemble import IsolationForest
from sklearn.preprocessing import StandardScaler

FEATURE_NAMES: List[str] = [
    "score_variance",
    "score_range",
    "rater_mean",
    "team_mean_deviation",
    "reciprocal_gap",
    "criterion_spread_mean",
]


def generate_synthetic_honest_dataset(
    n_samples: int = 1200,
    seed: int = 42,
) -> np.ndarray:
    """
    Generate deterministic synthetic feature vectors representing realistic
    honest student raters (differentiated criteria, realistic means 2.4-4.5,
    robust alignment with median peer consensus, zero/low reciprocal bias).

    Per SRS F17 (Sprint 3): when real historical anomalies are scarce at launch,
    train/calibrate on realistic synthetic rating distributions.
    """
    rng = np.random.default_rng(seed)

    # Simulate realistic honest criterion matrices directly, then extract exact feature distributions!
    rows: List[List[float]] = []
    for _ in range(n_samples):
        n_teammates = int(rng.choice([2, 3, 4]))
        rater_bias = float(rng.normal(loc=0.0, scale=0.25))
        all_scores: List[int] = []
        entry_stds: List[float] = []

        for _t in range(n_teammates):
            teammate_quality = float(rng.uniform(2.6, 4.4))
            cell_scores = np.clip(
                np.rint(
                    rng.normal(loc=teammate_quality + rater_bias, scale=0.55, size=4)
                ),
                1,
                5,
            ).astype(int)
            # Ensure honest raters aren't accidentally purely zero-variance uniform
            all_scores.extend(cell_scores.tolist())
            entry_stds.append(float(np.std(cell_scores)))

        if len(set(all_scores)) == 1:
            # Perturb one criterion by 1 step to represent honest differentiation
            all_scores[0] = 4 if all_scores[0] == 5 else all_scores[0] + 1

        arr = np.array(all_scores, dtype=float)
        score_variance = float(np.var(arr))
        score_range = float(np.max(arr) - np.min(arr))
        rater_mean = float(np.mean(arr))
        criterion_spread_mean = float(np.mean(entry_stds))
        team_mean_deviation = float(np.clip(abs(rng.normal(loc=0.35, scale=0.22)), 0.0, 0.95))
        # Most honest raters have ~0 reciprocal gap; small noise up to ~0.55 occurs naturally
        reciprocal_gap = float(
            0.0 if rng.random() < 0.55 else np.clip(abs(rng.normal(loc=0.25, scale=0.16)), 0.0, 0.65)
        )

        rows.append([
            score_variance,
            score_range,
            rater_mean,
            team_mean_deviation,
            reciprocal_gap,
            criterion_spread_mean,
        ])

    return np.array(rows, dtype=float)


class RatingIsolationForestDetector:
    """StandardScaler + IsolationForest pipeline for per-rater anomaly scoring."""

    def __init__(self, contamination: float = 0.015, seed: int = 42) -> None:
        self.contamination = contamination
        self.seed = seed
        self.scaler = StandardScaler()
        self.model = IsolationForest(
            n_estimators=200,
            contamination=contamination,
            max_samples="auto",
            random_state=seed,
        )
        self.training_samples = 1200
        self.calibration_min = 0.0
        self.calibration_max = 0.0
        self._fit_synthetic()

    def _fit_synthetic(self) -> None:
        X_train = generate_synthetic_honest_dataset(
            n_samples=self.training_samples,
            seed=self.seed,
        )
        X_scaled = self.scaler.fit_transform(X_train)
        self.model.fit(X_scaled)
        raw_scores = self.model.decision_function(X_scaled)
        self.calibration_min = float(np.percentile(raw_scores, 1))
        self.calibration_max = float(np.percentile(raw_scores, 99))

    def extract_rater_features(
        self,
        ratings: List[Dict[str, Any]],
    ) -> Tuple[List[int], np.ndarray, Dict[int, Dict[str, float]]]:
        """
        Compute the 6-element feature vector per rater from the peer rating matrix
        using robust median peer consensus.
        """
        by_rater: Dict[int, List[Dict[str, Any]]] = defaultdict(list)
        by_ratee: Dict[int, List[Dict[str, Any]]] = defaultdict(list)
        pair_means: Dict[Tuple[int, int], float] = {}

        for row in ratings:
            rater_id = int(row["rater_id"])
            ratee_id = int(row["ratee_id"])
            if rater_id == ratee_id:
                continue

            effort = int(row["effort"])
            reliability = int(row["reliability"])
            communication = int(row["communication"])
            quality = int(row["quality"])
            mean_score = (effort + reliability + communication + quality) / 4.0

            enriched = {
                "rater_id": rater_id,
                "ratee_id": ratee_id,
                "scores": [effort, reliability, communication, quality],
                "mean_score": mean_score,
            }
            by_rater[rater_id].append(enriched)
            by_ratee[ratee_id].append(enriched)
            pair_means[(rater_id, ratee_id)] = mean_score

        rater_ids = sorted(by_rater.keys())
        vectors: List[List[float]] = []
        feature_map: Dict[int, Dict[str, float]] = {}

        for rater_id in rater_ids:
            entries = by_rater[rater_id]
            all_scores = [s for e in entries for s in e["scores"]]
            arr = np.array(all_scores, dtype=float)

            score_variance = float(np.var(arr))
            score_range = float(np.max(arr) - np.min(arr)) if len(arr) else 0.0
            rater_mean = float(np.mean(arr)) if len(arr) else 0.0

            per_entry_stds = [float(np.std(np.array(e["scores"], dtype=float))) for e in entries]
            criterion_spread_mean = float(np.mean(per_entry_stds)) if per_entry_stds else 0.0

            deviations: List[float] = []
            max_recip_gap = 0.0

            for e in entries:
                ratee_id = e["ratee_id"]
                given_mean = e["mean_score"]
                other_scores = [
                    other["mean_score"]
                    for other in by_ratee.get(ratee_id, [])
                    if other["rater_id"] != rater_id
                ]
                if len(other_scores) >= 2:
                    # Robust median resists single compromised raters skewing consensus
                    peer_consensus = float(np.median(other_scores))
                    deviations.append(abs(given_mean - peer_consensus))
                elif len(other_scores) == 1:
                    peer_consensus = float(other_scores[0])
                    deviations.append(abs(given_mean - peer_consensus))
                else:
                    peer_consensus = given_mean

                reverse_score = pair_means.get((ratee_id, rater_id))
                if reverse_score is not None and given_mean >= 4.25 and reverse_score >= 4.25:
                    reverse_others = [
                        other["mean_score"]
                        for other in by_ratee.get(rater_id, [])
                        if other["rater_id"] != ratee_id
                    ]
                    reverse_consensus = (
                        float(np.median(reverse_others)) if reverse_others else reverse_score
                    )
                    gap_a = max(0.0, given_mean - peer_consensus)
                    gap_b = max(0.0, reverse_score - reverse_consensus)
                    avg_peer_gap = (gap_a + gap_b) / 2.0

                    other_targets = [
                        other["mean_score"]
                        for other in entries
                        if other["ratee_id"] != ratee_id
                    ]
                    clique_gap = (
                        max(0.0, given_mean - float(np.mean(other_targets)))
                        if other_targets
                        else 0.0
                    )
                    max_recip_gap = max(max_recip_gap, avg_peer_gap, clique_gap)

            team_mean_deviation = float(np.mean(deviations)) if deviations else 0.0

            vec = [
                round(score_variance, 4),
                round(score_range, 4),
                round(rater_mean, 4),
                round(team_mean_deviation, 4),
                round(max_recip_gap, 4),
                round(criterion_spread_mean, 4),
            ]
            vectors.append(vec)
            feature_map[rater_id] = {
                "score_variance": round(score_variance, 4),
                "score_range": round(score_range, 4),
                "rater_mean": round(rater_mean, 4),
                "team_mean_deviation": round(team_mean_deviation, 4),
                "reciprocal_gap": round(max_recip_gap, 4),
                "criterion_spread_mean": round(criterion_spread_mean, 4),
                "teammates_rated": float(len(entries)),
            }

        if not vectors:
            return [], np.empty((0, len(FEATURE_NAMES)), dtype=float), {}

        return rater_ids, np.array(vectors, dtype=float), feature_map

    def detect_anomalies(
        self,
        round_id: int,
        ratings: List[Dict[str, Any]],
    ) -> Tuple[List[Dict[str, Any]], List[Dict[str, Any]]]:
        """
        Run IsolationForest on every rater's feature vector.

        Returns:
            (ml_flags, rater_diagnostics)
        """
        rater_ids, X_raw, feature_map = self.extract_rater_features(ratings)
        if len(rater_ids) == 0:
            return [], []

        X_scaled = self.scaler.transform(X_raw)
        raw_decisions = self.model.decision_function(X_scaled)
        preds = self.model.predict(X_scaled)

        flags: List[Dict[str, Any]] = []
        diagnostics: List[Dict[str, Any]] = []

        span = max(0.12, abs(self.calibration_max - self.calibration_min))

        for idx, rater_id in enumerate(rater_ids):
            raw_dec = float(raw_decisions[idx])
            pred = int(preds[idx])
            feats = feature_map[rater_id]

            normalized_anomaly = 0.62 - (raw_dec / span)
            anomaly_score = round(float(np.clip(normalized_anomaly, 0.05, 0.99)), 4)

            is_anomaly = pred == -1 or raw_dec < 0.0

            diagnostics.append({
                "rater_id": rater_id,
                "is_anomaly": bool(is_anomaly),
                "prediction": pred,
                "raw_decision_score": round(raw_dec, 4),
                "anomaly_score": anomaly_score,
                "features": feats,
            })

            if not is_anomaly:
                continue

            if anomaly_score >= 0.80:
                severity = "high"
            elif anomaly_score >= 0.65:
                severity = "medium"
            else:
                severity = "low"

            reasons: List[str] = []
            if feats["score_variance"] <= 0.08:
                reasons.append(f"near-zero rating variance ({feats['score_variance']:.2f})")
            if feats["team_mean_deviation"] >= 1.0:
                reasons.append(f"high team-consensus deviation ({feats['team_mean_deviation']:.2f})")
            if feats["reciprocal_gap"] >= 0.80:
                reasons.append(f"reciprocal inflation gap ({feats['reciprocal_gap']:.2f})")
            if feats["rater_mean"] >= 4.65 or feats["rater_mean"] <= 2.10:
                reasons.append(f"skewed rater average ({feats['rater_mean']:.2f}/5)")

            reason_suffix = (
                " Key drivers: " + ", ".join(reasons) + "."
                if reasons
                else " Multi-feature rating pattern diverges from normal peer distribution."
            )

            flags.append({
                "round_id": round_id,
                "rater_id": rater_id,
                "flag_type": "ml_anomaly",
                "anomaly_score": anomaly_score,
                "severity": severity,
                "flag_details": {
                    "model": "IsolationForest",
                    "raw_decision_score": round(raw_dec, 4),
                    "features": feats,
                    "reason": (
                        f"Scikit-learn IsolationForest flagged rater (anomaly score {anomaly_score:.2f})."
                        f"{reason_suffix}"
                    ),
                },
            })

        return flags, diagnostics
