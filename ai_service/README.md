# FairShare Python AI Microservice (Member 4 — F17 / F19)

Lightweight FastAPI service that analyzes anonymized peer-rating matrices and detects rating integrity issues:
- **Uniform Scoring (`uniform_scoring`)**: Zero-variance / identical scoring across teammates and criteria.
- **Reciprocal Inflation (`reciprocal_inflation`)**: Mutual high ratings (`>= 4.5`) diverging from peer consensus or showing clique bias.
- **Extreme Outlier (`extreme_outlier`)**: Scores deviating `>= 1.5` points from the team's consensus mean.

*(Sprint 3 extends `/check-ratings` with Scikit-learn `IsolationForest` anomaly scoring.)*

## Running Locally

```bash
cd ai_service
pip install -r requirements.txt
uvicorn main:app --host 127.0.0.1 --port 8001
```

Verify health:
- `GET http://127.0.0.1:8001/health`

Laravel's `RatingIntegrityService` automatically calls `POST http://127.0.0.1:8001/check-ratings` when an instructor closes a peer evaluation round, and falls back seamlessly to native PHP rule checks if this service is offline.
