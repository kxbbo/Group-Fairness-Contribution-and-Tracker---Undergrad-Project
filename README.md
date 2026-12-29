# FairShare: Group Project Contribution and Fairness Tracker
A CSE-470 BRAC University Project

**FairShare** is an intelligent web platform where student teams plan work, upload verifiable evidence of contribution, and evaluate each other anonymously. Instructors receive an explainable fairness score for every member, early warnings about struggling teams, and suggested grade adjustments.

---

## Tech Stack
* **Web Framework:** Laravel 12 (PHP 8.2+) / Full MVC Architecture (Eloquent ORM, Blade Templating, CSRF Protection)
* **Database:** MySQL 8.0 (InnoDB) / utf8mb4
* **Frontend:** Blade, HTML5, CSS3, JavaScript (ES6+), Bootstrap 5.3
* **AI/ML Microservice:** Python 3 (FastAPI/Flask + Scikit-Learn Isolation Forest)

---

## Implemented Features

### 0. F1 — Course and Fairness-Formula Setup (SRS Core Feature - Member 1)
Instructors create and edit courses from the main site (`/courses`, also linked from the navigation bar and home page):
* **Course setup:** code, title, description, team size limits and number of evaluation rounds, plus optional milestones.
* **Fairness formula:** the 5 weights (verified tasks, peer rating, hours, evidence, attendance) must total exactly **100**; anything else is rejected.
* **Audit log:** every weight change is written to `audit_logs` (`weights_updated`).
* **Files:** `CourseController.php`, `Course.php`, `Milestone.php`, `AuditLog.php`, `resources/views/courses/` (all pages use the shared `layouts/app` layout).

### 1. F6 — Weighted Task Management (SRS Core Feature)
A 4-stage Kanban task board (`To Do`, `In Progress`, `In Review`, `Done`):
* **Difficulty Weighting:** Every task has a weight from **1 to 5** (1: Easy/Routine fix, 2: Minor/Standard, 3: Medium/Multi-component, 4: High/Complex architecture, 5: Very Complex/Core engine) which directly influences the fairness formula.
* **Assignee & Due Date:** Clear task ownership and deadline tracking.
* **SRS Transition Rules & Acceptance Criteria:**
  1. **Only the assignee** can start a task (`To Do` &rarr; `In Progress`).
  2. **Only a non-assignee teammate** can verify a task (`In Review` &rarr; `Done`).
  3. A member **cannot move a task directly to Done** (must pass through `In Review` for peer verification).
  4. Non-assignee reviewer may return a task from `In Review` back to `In Progress` with a specific review note.

### 2. F11 — Evidence Vault (SRS Verification Feature)
A tamper-evident file vault linking work deliverables to specific tasks:
* **Cryptographic Integrity:** Computes SHA-256 hash on upload and verifies tamper-resistance.
* **Version Management:** Incremental file versioning per task (`v1`, `v2`, ...).
* **Strict Validation:** Restricts uploads to <10MB and supported formats (`pdf`, `zip`, `docx`, `png`, `jpg`, `txt`, `py`, `sql`, `md`).

### 3. F14 — Contribution Analytics
Team members and instructors can review verified task-weight shares, approved time-log hours, meeting attendance rates, and evidence uploads:
* **Date Filtering:** Analytics can be limited to a selected date range.
* **Visibility:** Students see their own metrics alongside team averages; course instructors and admins can see every team member.
* **Fair Allocation:** Confirmed shared-task splits and recorded handover credits are included in verified task shares.
* **Routes:** Open `/analytics` to select a team or `/teams/{teamId}/analytics` for its report.

### 4. F15 — Last-Minute Rush Detector
Milestone timelines classify each member's verified task weight using the interval from the previous milestone deadline (or course creation for the first milestone) through the current deadline:
* **Rush Window:** The final 20% of each interval.
* **Classification:** "Rushing" when strictly more than 50% of verified task weight falls in that window; otherwise "Steady."
* **Supporting Activity:** Evidence uploads and approved time logs are shown for the full interval and rush window. Members without verified task weight are marked as having insufficient verified work.
* **Visibility:** Students see their own results; course instructors and admins can see all team members.
* **Routes:** Open `/rush` to select a team or `/teams/{teamId}/rush` for its timeline.

### 5. F16 — Anonymous Peer Evaluation Rounds (SRS Evaluation Feature - Member 4)
A confidential peer evaluation system enabling team members to evaluate each other across core sprint dimensions:
* **Evaluation Dimensions:** Rated on a scale of **1 to 5** across:
  1. **Effort & Initiative** (1: Minimal, 5: Outstanding initiative)
  2. **Reliability & Deadlines** (1: Unreliable, 5: Highly dependable)
  3. **Communication & Teamwork** (1: Unresponsive, 5: Exemplary)
  4. **Quality of Deliverables** (1: Substandard, 5: Flawless)
* **SRS Transition Rules & Acceptance Criteria:**
  1. **Strict Anonymity:** Ratings and feedback are completely anonymous. Teammates can never see who assigned which score.
  2. **One-Time Submission:** Exactly one submission per rater per round. Once submitted, ratings cannot be edited or resubmitted.
  3. **No Self-Rating:** A member evaluates only their teammates; self-evaluation is strictly prohibited and blocked by database and business logic constraints.
  4. **Round Schedule Window:** Submissions are only accepted when the round is in `open` status and within its scheduled time window (`opens_at` to `closes_at`).

### 6. F17 — AI Rating Integrity Service (Scikit-Learn Isolation Forest + PHP Fallback) (Sprint 2–3 — Member 4)
* **Python FastAPI + ML Microservice (`ai_service/main.py` & `ai_service/integrity_ml.py`):** Exposes `/health` and `/check-ratings` on `http://127.0.0.1:8001` (or `8002` via `AI_SERVICE_URL` in `.env`) combining deterministic rules (`uniform_scoring`, `reciprocal_inflation`, `extreme_outlier`) with a **Scikit-learn `IsolationForest`** (`ml_anomaly`) trained on synthetic honest-rater behavior across variance, score range, rater mean, consensus deviation, and reciprocal collusion gaps.
* **Automatic PHP Rule Fallback:** If the Python service is offline, `App\Services\RatingIntegrityService` automatically runs the rule checks natively in PHP and persists flags to `rating_flags`.

### 7. F18 — Explainable Fairness Engine & What-If Simulator (Sprint 3 — Member 4)
* **Multi-Factor Fairness Calculator (`App\Services\FairnessCalculator`):** Computes normalized `0–100` member scores using dynamic Course weights (F1) across:
  1. Verified tasks (F6–F7) including confirmed contribution splits (F9) & handover credits (F10)
  2. AI-filtered peer evaluations (F16–F17 down-weighted via `RatingFlag::combinedMultiplier`)
  3. Approved time logs & bounded plausibility deductions (F12)
  4. Valid non-tampered SHA-256 deliverables (F11)
  5. Verified meeting attendance percentages (F13)
* **Interactive What-If Simulator & Chart.js Analytics (`FairnessController`, `/fairness`):** Adjust the 5 formula weights live with instant visual & server-side previews **without mutating stored `fairness_scores` or course settings**; instructors can explicitly save new weights with audit logging.

### 8. F19 — Confidential Student Concerns (Sprint 4 — Member 4)
* **Confidential Student Concerns (`Concern`, `ConcernController`, `/concerns`):** Private issue submission visible strictly to the student author and course instructors/admins, with status updates (`pending`, `under_review`, `resolved`, `dismissed`) and instructor replies.

### 9. F20 — Grade-Adjustment Suggestions & Exports (Sprint 4 — Member 4)
* **Grade Multipliers & Overrides (`GradeSuggestion`, `GradeSuggestionService`, `/reports`):** Derives suggested factors (`0.70x–1.15x`) from F18 fairness scores; rejects any override missing a written `override_reason` and logs changes to `audit_logs`.
* **CSV & PDF Exports (`ReportController`, `SimplePdfBuilder`):** Generates downloadable team and individual reports matching exact on-screen breakdown data.

---

## Repository Structure (Laravel 12 MVC)
```
├── app/
│   ├── Http/
│   │   └── Controllers/
│   │       ├── Controller.php         # Base Laravel Controller
│   │       ├── CourseController.php   # Feature 1: Course & Fairness-Formula Setup (Member 1)
│   │       ├── TaskController.php     # Feature 6: Weighted Task Board & Rule Enforcement
│   │       ├── EvidenceController.php # Feature 11: Evidence Vault & Cryptographic Verification
│   │       ├── AnalyticsController.php # Features 14 & 15: Contribution and rush reports
│   │       ├── ConcernController.php  # Feature 19: Confidential student concerns (Member 4)
│   │       ├── FairnessController.php # Feature 18: Fairness Breakdown & What-If Simulator (Member 4)
│   │       ├── PeerRatingController.php # Feature 16 & 17: Peer Evaluations & Integrity Flags (Member 4)
│   │       └── ReportController.php   # Feature 20: Grade adjustments & PDF/CSV reports (Member 4)
│   ├── Services/
│   │   ├── ContributionAnalyticsService.php # Features 14 & 15: Metric and milestone calculations
│   │   ├── FairnessCalculator.php # Feature 18: Multi-factor fairness scoring engine (Member 4)
│   │   ├── GradeSuggestionService.php # Feature 20: Suggested factors & override validation (Member 4)
│   │   ├── RatingIntegrityService.php # Feature 17: FastAPI HTTP client + PHP rule fallback
│   │   └── SimplePdfBuilder.php   # Feature 20: Zero-dependency PDF 1.4 export generator
│   ├── Models/
│   │   ├── User.php                   # Authenticatable User model & relationships
│   │   ├── Team.php                   # Team model with members, leader, course
│   │   ├── Course.php                 # Course model
│   │   ├── TeamMember.php             # Team member pivot model
│   │   ├── Task.php                   # Weighted Task model with F6/F9/F10 allocation logic
│   │   ├── EvidenceFile.php           # Evidence file model with SHA-256 hashing
│   │   ├── FairnessScore.php          # Feature 18: Stored explainable fairness snapshots
│   │   ├── Concern.php                # Feature 19: Confidential student concern model
│   │   ├── GradeSuggestion.php        # Feature 20: Grade adjustment suggestion & override model
│   │   ├── PeerRound.php              # Feature 16: Peer evaluation round model
│   │   ├── PeerRating.php             # Feature 16: Peer rating matrix model
│   │   └── RatingFlag.php             # Feature 17: Integrity flags & down-weight multipliers
├── ai_service/                        # Python FastAPI + ML microservice for F17 rating checks
│   ├── main.py                        # /health and /check-ratings FastAPI endpoints
│   ├── integrity_ml.py                # Scikit-learn IsolationForest detector + synthetic trainer
│   └── requirements.txt               # FastAPI, Uvicorn, Pandas, NumPy, Scikit-learn
│   └── Providers/
│       └── AppServiceProvider.php     # Application service provider
├── bootstrap/
│   ├── app.php                        # Laravel 12 application bootstrap & middleware
│   └── providers.php                  # Service provider registry
├── config/
│   ├── app.php                        # Application configuration
│   ├── database.php                   # MySQL Eloquent configuration
│   ├── filesystems.php                # Storage configuration
│   └── session.php                    # Session driver configuration
├── database/
│   ├── fairshare_database.sql         # Complete MySQL 8.0 schema (24 tables)
│   ├── fairshare_seed.sql             # Realistic demo & testing seed data
│   └── README.md                      # Database import instructions
├── public/
│   ├── css/
│   │   └── fairshare.css              # Custom styling
│   ├── js/
│   │   └── main.js                    # Custom scripts
│   └── index.php                      # Laravel front controller entry point
├── resources/
│   └── views/
│       ├── layouts/
│       │   └── app.blade.php          # Main layout with user switcher & navigation
│       ├── home.blade.php             # Landing page
│       ├── tasks/                     # F6 Weighted Task views
│       │   ├── teams.blade.php        # Team selector
│       │   ├── board.blade.php        # 4-Column Kanban board
│       │   ├── create.blade.php       # Task creation form
│       │   └── edit.blade.php         # Task edit form
│       ├── evidence/                  # F11 Evidence Vault views
│       │   ├── tasks.blade.php        # Task selector
│       │   ├── index.blade.php        # Evidence list & verify
│       │   └── create.blade.php       # File upload form
│       ├── analytics/                 # F14 Contribution Analytics views
│       ├── rush/                      # F15 Last-Minute Rush Detector views
│       ├── fairness/                  # F18 Fairness Breakdown & What-If Simulator views
│       ├── reports/                   # F20 Grade Adjustments & Export views
│       ├── concerns/                  # F19 Confidential Student Concerns views
│       └── evaluations/               # F16 & F17 Peer Evaluation & ML views (Member 4)
│           ├── index.blade.php        # Rounds list & completion status
│           ├── create.blade.php       # 4-Criteria rating matrix form
│           └── show.blade.php         # Sealed receipt & anonymity confirmation
├── routes/
│   ├── web.php                        # Web routes, including F13, F14 and F15
│   └── console.php                    # Console routes
├── storage/                           # Storage logs, framework caches, and uploaded evidence
├── .env.example                       # Environment template
├── artisan                            # Laravel CLI runner
├── composer.json                      # PHP dependencies & PSR-4 autoloading
└── README.md
```

---

## Getting Started

### 1. Database Setup
1. Ensure MySQL (8.0+) is running.
2. Import the schema and seed data:
   ```bash
   mysql -u root -p < database/fairshare_database.sql
   mysql -u root -p < database/fairshare_seed.sql
   ```
   *(See [database/README.md](database/README.md) for detailed credentials and options)*

### 2. Configure Environment
1. Copy `.env.example` to `.env`:
   ```bash
   cp .env.example .env
   ```
2. Verify MySQL and AI microservice settings in `.env`:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=fairshare_db
   DB_USERNAME=root
   DB_PASSWORD=

   AI_SERVICE_URL=http://127.0.0.1:8002
   ```

### 3. Run Python AI Service (Uvicorn) & Laravel on Localhost

1. **Terminal 1 — Start Python FastAPI + Scikit-learn ML Service (F17):**
   ```bash
   cd ai_service
   pip install -r requirements.txt
   uvicorn main:app --host 127.0.0.1 --port 8002
   ```
   Verify it is running at `http://127.0.0.1:8002/health` *(if left offline, Laravel seamlessly uses its native PHP rule-based fallback)*.

2. **Terminal 2 — Install PHP Dependencies & Start Laravel:**
   *(Ensure MySQL is running on port `3306`, e.g., via XAMPP Control Panel.)*
   ```bash
   composer install
   php artisan key:generate
   php artisan serve --host=127.0.0.1 --port=8080
   ```
   *(You can omit `--port=8080` to run on Laravel's default `http://127.0.0.1:8000`.)*

3. Open **`http://127.0.0.1:8080`** in your browser.

---

## Testing F6 Transition Rules
In the top-right corner of the navigation bar, an **Actor / Simulated User Switcher** dropdown is provided. You can switch between team members (e.g., Alice Vance, Bob Chen, Charlie Davis) to test:
* **Assignee Rule:** Only the task assignee will see the "Start Working &rarr;" button to move a task from `To Do` to `In Progress`. Other members will see "Assignee only" disabled.
* **Submit for Review:** The assignee moves the task from `In Progress` to `In Review`.
* **Peer Reviewer Rule:** Only non-assignee teammates will see the "Verify & Mark Done &check;" or "Return for Revisions" buttons. The assignee cannot verify their own work.
* **Direct Done Prohibition:** Direct transition from `To Do` to `Done` is strictly blocked in both UI and backend validation.
