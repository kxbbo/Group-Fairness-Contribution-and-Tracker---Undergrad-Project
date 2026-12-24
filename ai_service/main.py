"""
FairShare AI Rating Integrity Microservice (Member 4 — F17 Sprint 2 + Sprint 3 ML)

FastAPI service inspecting anonymized peer evaluation rating matrices using:
1. Deterministic Integrity Rules:
   - Uniform Scoring (`uniform_scoring`)
   - Reciprocal Inflation (`reciprocal_inflation`)
   - Extreme Outliers (`extreme_outlier`)
2. Scikit-Learn Isolation Forest ML (`ml_anomaly`):
   - Trains on deterministic synthetic honest-rating profiles and detects
     multi-feature rater anomalies across variance, range, consensus deviation,
     and reciprocal inflation gaps.
"""

from __future__ import annotations

from collections import defaultdict
from typing import Any, Dict, List, Optional, Tuple

import numpy as np
import sklearn
from fastapi import FastAPI
from pydantic import BaseModel, Field

from integrity_ml import FEATURE_NAMES, RatingIsolationForestDetector

app = FastAPI(
    title="FairShare AI Rating Integrity Service",
    description="Detects anomalous peer evaluation behavior (Rules + Scikit-Learn IsolationForest).",
    version="3.0.0",
)

detector = RatingIsolationForestDetector(contamination=0.015, seed=42)


class RatingEntry(BaseModel):
    rater_id: int
    ratee_id: int
    effort: int = Field(..., ge=1, le=5)
    reliability: int = Field(..., ge=1, le=5)
    communication: int = Field(..., ge=1, le=5)
    quality: int = Field(..., ge=1, le=5)


class CheckRatingsRequest(BaseModel):
    round_id: int
    ratings: List[RatingEntry] = Field(default_factory=list)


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
    ml_model: str = "scikit-learn IsolationForest"
    ml_diagnostics: List[Dict[str, Any]] = Field(default_factory=list)
    flags: List[FlagResult]


def analyze_ratings_rule_based(round_id: int, ratings: List[RatingEntry]) -> List[FlagResult]:
    """Run the 3 deterministic F17 integrity rules across all submitted ratings."""
    if not ratings:
        return []

    flags: List[FlagResult] = []
    seen_keys = set()

    def add_flag(
        rater_id: int,
        flag_type: str,
        anomaly_score: float,
        severity: str,
        details: Dict[str, Any],
    ) -> None:
        key = (rater_id, flag_type)
        if key in seen_keys:
            return
        seen_keys.add(key)
        flags.append(
            FlagResult(
                round_id=round_id,
                rater_id=rater_id,
                flag_type=flag_type,
                anomaly_score=round(float(anomaly_score), 4),
                severity=severity,
                flag_details=details,
            )
        )

    by_rater: Dict[int, List[Dict[str, Any]]] = defaultdict(list)
    by_ratee: Dict[int, List[Dict[str, Any]]] = defaultdict(list)
    pair_scores: Dict[Tuple[int, int], float] = {}

    for r in ratings:
        if r.rater_id == r.ratee_id:
            continue
        mean_score = (r.effort + r.reliability + r.communication + r.quality) / 4.0
        entry = {
            "rater_id": r.rater_id,
            "ratee_id": r.ratee_id,
            "scores": [r.effort, r.reliability, r.communication, r.quality],
            "mean_score": mean_score,
        }
        by_rater[r.rater_id].append(entry)
        by_ratee[r.ratee_id].append(entry)
        pair_scores[(r.rater_id, r.ratee_id)] = mean_score

    # Rule 1: Uniform Scoring (zero variance across all criteria)
    uniform_raters = set()
    for rater_id, entries in by_rater.items():
        all_scores = [s for e in entries for s in e["scores"]]
        if len(all_scores) >= 4 and len(set(all_scores)) == 1:
            uniform_raters.add(rater_id)
            constant_val = int(all_scores[0])
            is_extreme = constant_val in (1, 5)
            severity = "high" if is_extreme else "medium"
            anomaly_score = 0.9000 if is_extreme else 0.7500
            add_flag(
                rater_id=rater_id,
                flag_type="uniform_scoring",
                anomaly_score=anomaly_score,
                severity=severity,
                details={
                    "rule": "uniform_scoring",
                    "score_variance": 0.0,
                    "rater_mean": float(constant_val),
                    "uniform_value": constant_val,
                    "teammates_rated": len(entries),
                    "reason": (
                        f"All {len(all_scores)} criterion scores submitted by this rater are "
                        f"identical ({constant_val}/5, zero variance)."
                    ),
                },
            )

    # Rule 2: Reciprocal Inflation (mutual >= 4.5 exceeding consensus or clique bias)
    reciprocal_raters = set()
    for (rater_a, rater_b), score_ab in pair_scores.items():
        if rater_a >= rater_b or (rater_b, rater_a) not in pair_scores:
            continue
        if rater_a in uniform_raters or rater_b in uniform_raters:
            continue

        score_ba = pair_scores[(rater_b, rater_a)]
        if score_ab < 4.5 or score_ba < 4.5:
            continue

        others_for_b = [e["mean_score"] for e in by_ratee[rater_b] if e["rater_id"] != rater_a]
        others_for_a = [e["mean_score"] for e in by_ratee[rater_a] if e["rater_id"] != rater_b]

        b_peer_mean = float(np.mean(others_for_b)) if others_for_b else score_ab
        a_peer_mean = float(np.mean(others_for_a)) if others_for_a else score_ba

        gap_b = score_ab - b_peer_mean
        gap_a = score_ba - a_peer_mean

        a_to_others = [e["mean_score"] for e in by_rater[rater_a] if e["ratee_id"] != rater_b]
        b_to_others = [e["mean_score"] for e in by_rater[rater_b] if e["ratee_id"] != rater_a]

        a_clique_gap = (score_ab - float(np.mean(a_to_others))) if a_to_others else 0.0
        b_clique_gap = (score_ba - float(np.mean(b_to_others))) if b_to_others else 0.0

        has_peer_inflation = bool(others_for_a and others_for_b and gap_a >= 0.75 and gap_b >= 0.75)
        has_clique_inflation = bool(a_to_others and b_to_others and a_clique_gap >= 1.25 and b_clique_gap >= 1.25)

        if has_peer_inflation or has_clique_inflation:
            reciprocal_raters.add(rater_a)
            reciprocal_raters.add(rater_b)
            avg_gap = max((gap_a + gap_b) / 2.0, (a_clique_gap + b_clique_gap) / 2.0)
            anomaly_score = min(0.9900, 0.7000 + (avg_gap * 0.12))
            severity = "high" if avg_gap >= 1.25 else "medium"

            for member_id, partner_id, given_score, partner_peer_mean in [
                (rater_a, rater_b, score_ab, b_peer_mean),
                (rater_b, rater_a, score_ba, a_peer_mean),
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
                            f"Mutual high rating pair detected ({score_ab:.2f} / {score_ba:.2f}) "
                            f"exceeding other teammates' consensus by {avg_gap:.2f} points."
                        ),
                    },
                )

    # Rule 3: Extreme Outlier vs Clean Team Consensus (deviation >= 1.5)
    compromised_raters = uniform_raters | reciprocal_raters
    outlier_events: Dict[int, List[Dict[str, Any]]] = defaultdict(list)

    for r in ratings:
        if r.rater_id == r.ratee_id:
            continue
        entry_mean = (r.effort + r.reliability + r.communication + r.quality) / 4.0
        others = [
            e["mean_score"]
            for e in by_ratee[r.ratee_id]
            if e["rater_id"] != r.rater_id and e["rater_id"] not in compromised_raters
        ]
        if len(others) < 2:
            continue

        peer_mean = float(np.mean(others))
        diff = entry_mean - peer_mean
        abs_diff = abs(diff)
        if abs_diff >= 1.5:
            outlier_events[r.rater_id].append(
                {
                    "ratee_id": r.ratee_id,
                    "given_mean": round(entry_mean, 2),
                    "peer_consensus_mean": round(peer_mean, 2),
                    "deviation": round(abs_diff, 2),
                    "direction": "inflation" if diff > 0 else "deflation",
                }
            )

    for rater_id, events in outlier_events.items():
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
                    f"Submitted score(s) deviated by {max_dev:.2f} points from the rest of "
                    "the team's consensus (>= 1.50 threshold)."
                ),
            },
        )

    return flags


@app.get("/health")
def health() -> Dict[str, Any]:
    return {
        "status": "ok",
        "service": "fairshare-ai-integrity",
        "engine": "python_fastapi_isolation_forest",
        "ml_model": "IsolationForest",
        "sklearn_version": sklearn.__version__,
        "training_samples": detector.training_samples,
        "features": FEATURE_NAMES,
    }


@app.post("/check-ratings", response_model=CheckRatingsResponse)
def check_ratings(payload: CheckRatingsRequest) -> CheckRatingsResponse:
    rule_flags = analyze_ratings_rule_based(payload.round_id, payload.ratings)

    raw_dicts = [r.model_dump() for r in payload.ratings]
    ml_raw_flags, ml_diagnostics = detector.detect_anomalies(payload.round_id, raw_dicts)
    ml_flags = [FlagResult(**item) for item in ml_raw_flags]

    combined_flags = rule_flags + ml_flags
    unique_raters = {r.rater_id for r in payload.ratings if r.rater_id != r.ratee_id}

    return CheckRatingsResponse(
        round_id=payload.round_id,
        engine="python_fastapi_isolation_forest",
        raters_analyzed=len(unique_raters),
        ratings_analyzed=len(payload.ratings),
        ml_model=f"scikit-learn IsolationForest ({sklearn.__version__})",
        ml_diagnostics=ml_diagnostics,
        flags=combined_flags,
    )
