# FairShare Python AI Microservice (Member 4 — F17 Sprint 2 + Sprint 3 ML)

FastAPI + Scikit-learn microservice that analyzes anonymized peer-rating matrices and detects rating integrity issues:
- **Uniform Scoring (`uniform_scoring`)**: Zero-variance / identical scoring across teammates and criteria.
- **Reciprocal Inflation (`reciprocal_inflation`)**: Mutual high ratings (`>= 4.5`) diverging from peer consensus or showing clique bias.
- **Extreme Outlier (`extreme_outlier`)**: Scores deviating `>= 1.5` points from the team's consensus mean.
- **Isolation Forest ML (`ml_anomaly`)**: Scikit-learn `IsolationForest` trained on 1,200 synthetic honest-rater feature profiles across `score_variance`, `score_range`, `rater_mean`, `team_mean_deviation`, `reciprocal_gap`, and `criterion_spread_mean`.

## Running Locally

```bash
cd ai_service
pip install -r requirements.txt
uvicorn main:app --host 127.0.0.1 --port 8002
```

*(Note: default `.env` in Laravel uses `AI_SERVICE_URL=http://127.0.0.1:8002`; adjust to `8001` or `8002` as needed.)*

Verify health:
- `GET http://127.0.0.1:8002/health`

Laravel's `RatingIntegrityService` automatically calls `POST http://127.0.0.1:8002/check-ratings` when an instructor closes or scans a peer evaluation round, and falls back seamlessly to native PHP rule checks if this service is offline.
