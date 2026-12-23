-- Incremental, repeatable F14/F15 demo data.
-- Import after fairshare_seed.sql. This does not drop or reset existing data.
USE `fairshare_db`;

SET @instructor_id := (SELECT `id` FROM `users` WHERE `email` = 'instructor@fairshare.edu' LIMIT 1);
SET @alex_id := (SELECT `id` FROM `users` WHERE `email` = 'alex@student.edu' LIMIT 1);
SET @brian_id := (SELECT `id` FROM `users` WHERE `email` = 'brian@student.edu' LIMIT 1);
SET @clara_id := (SELECT `id` FROM `users` WHERE `email` = 'clara@student.edu' LIMIT 1);
SET @david_id := (SELECT `id` FROM `users` WHERE `email` = 'david@student.edu' LIMIT 1);

-- Base demo accounts must exist before this script is imported.
SELECT
    IF(
        @instructor_id IS NOT NULL AND @alex_id IS NOT NULL AND @brian_id IS NOT NULL
            AND @clara_id IS NOT NULL AND @david_id IS NOT NULL,
        'Base demo accounts found.',
        'ERROR: Import fairshare_seed.sql first; required demo accounts are missing.'
    ) AS `preflight`;

INSERT INTO `courses`
    (`instructor_id`, `code`, `title`, `description`, `team_size_min`, `team_size_max`,
     `evaluation_rounds_count`, `formula_weights`, `is_active`, `created_at`, `updated_at`)
SELECT
    @instructor_id,
    'CSE470-F14F15',
    'F14/F15 Analytics Demonstration',
    'A dedicated sample course for contribution analytics and milestone rush reporting.',
    3,
    5,
    1,
    '{"tasks": 30, "peer_rating": 30, "hours": 15, "evidence": 15, "attendance": 10}',
    1,
    '2026-11-01 09:00:00',
    NOW()
WHERE @instructor_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `courses` WHERE `code` = 'CSE470-F14F15');

SET @course_id := (SELECT `id` FROM `courses` WHERE `code` = 'CSE470-F14F15' ORDER BY `id` LIMIT 1);

UPDATE `courses`
SET `created_at` = '2026-11-01 09:00:00',
    `updated_at` = NOW()
WHERE `id` = @course_id;

INSERT INTO `milestones` (`course_id`, `title`, `description`, `deadline`, `weight_percent`)
SELECT @course_id, 'Demo Milestone 1', 'First interval: Alex is rushing, Brian is exactly at 50%.',
       '2026-11-11 23:59:59', 50.00
WHERE @course_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM `milestones`
      WHERE `course_id` = @course_id AND `title` = 'Demo Milestone 1'
  );

INSERT INTO `milestones` (`course_id`, `title`, `description`, `deadline`, `weight_percent`)
SELECT @course_id, 'Demo Milestone 2', 'Second interval: demonstrates a new milestone window.',
       '2026-11-21 23:59:59', 50.00
WHERE @course_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM `milestones`
      WHERE `course_id` = @course_id AND `title` = 'Demo Milestone 2'
  );

SET @milestone1_id := (
    SELECT `id` FROM `milestones`
    WHERE `course_id` = @course_id AND `title` = 'Demo Milestone 1'
    ORDER BY `id` LIMIT 1
);
SET @milestone2_id := (
    SELECT `id` FROM `milestones`
    WHERE `course_id` = @course_id AND `title` = 'Demo Milestone 2'
    ORDER BY `id` LIMIT 1
);

UPDATE `milestones`
SET `deadline` = '2026-11-11 23:59:59', `weight_percent` = 50.00, `updated_at` = NOW()
WHERE `id` = @milestone1_id;
UPDATE `milestones`
SET `deadline` = '2026-11-21 23:59:59', `weight_percent` = 50.00, `updated_at` = NOW()
WHERE `id` = @milestone2_id;

INSERT INTO `teams` (`course_id`, `name`, `invite_code`, `leader_id`, `locked`)
SELECT @course_id, 'F14/F15 Demo Team', 'F14F15DEMO', @alex_id, 0
WHERE @course_id IS NOT NULL
  AND @alex_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM `teams`
      WHERE `course_id` = @course_id AND `name` = 'F14/F15 Demo Team'
  );

SET @team_id := (
    SELECT `id` FROM `teams`
    WHERE `course_id` = @course_id AND `name` = 'F14/F15 Demo Team'
    ORDER BY `id` LIMIT 1
);

INSERT INTO `team_members` (`team_id`, `user_id`, `role_title`, `joined_at`)
SELECT @team_id, @alex_id, 'Team Leader', '2026-11-01 09:00:00'
WHERE @team_id IS NOT NULL AND @alex_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `team_members` WHERE `team_id` = @team_id AND `user_id` = @alex_id AND `left_at` IS NULL);
INSERT INTO `team_members` (`team_id`, `user_id`, `role_title`, `joined_at`)
SELECT @team_id, @brian_id, 'Backend Lead', '2026-11-01 09:00:00'
WHERE @team_id IS NOT NULL AND @brian_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `team_members` WHERE `team_id` = @team_id AND `user_id` = @brian_id AND `left_at` IS NULL);
INSERT INTO `team_members` (`team_id`, `user_id`, `role_title`, `joined_at`)
SELECT @team_id, @clara_id, 'Frontend Lead', '2026-11-01 09:00:00'
WHERE @team_id IS NOT NULL AND @clara_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `team_members` WHERE `team_id` = @team_id AND `user_id` = @clara_id AND `left_at` IS NULL);
INSERT INTO `team_members` (`team_id`, `user_id`, `role_title`, `joined_at`)
SELECT @team_id, @david_id, 'Data Lead', '2026-11-01 09:00:00'
WHERE @team_id IS NOT NULL AND @david_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `team_members` WHERE `team_id` = @team_id AND `user_id` = @david_id AND `left_at` IS NULL);

INSERT INTO `tasks`
    (`team_id`, `milestone_id`, `assignee_id`, `title`, `description`, `difficulty_weight`,
     `status`, `due_date`, `verified_by`, `verified_at`)
SELECT `demo`.`team_id`, `demo`.`milestone_id`, `demo`.`assignee_id`, `demo`.`title`,
       `demo`.`description`, `demo`.`difficulty_weight`, 'done', `demo`.`due_date`,
       `demo`.`verified_by`, `demo`.`verified_at`
FROM (
    SELECT @team_id AS `team_id`, @milestone1_id AS `milestone_id`, @alex_id AS `assignee_id`,
           'F14/F15 Demo: Alex early M1' AS `title`, 'Verified early in milestone 1.' AS `description`,
           2 AS `difficulty_weight`, '2026-11-11 23:59:59' AS `due_date`,
           @brian_id AS `verified_by`, '2026-11-04 10:00:00' AS `verified_at`
    UNION ALL SELECT @team_id, @milestone1_id, @alex_id, 'F14/F15 Demo: Alex rush M1',
           'Verified in the final 20% of milestone 1.', 3, '2026-11-11 23:59:59', @brian_id, '2026-11-10 10:00:00'
    UNION ALL SELECT @team_id, @milestone1_id, @brian_id, 'F14/F15 Demo: Brian early M1',
           'Verified early in milestone 1.', 2, '2026-11-11 23:59:59', @alex_id, '2026-11-05 10:00:00'
    UNION ALL SELECT @team_id, @milestone1_id, @brian_id, 'F14/F15 Demo: Brian rush M1',
           'Verified in the final 20% of milestone 1.', 2, '2026-11-11 23:59:59', @alex_id, '2026-11-10 11:00:00'
    UNION ALL SELECT @team_id, @milestone1_id, @david_id, 'F14/F15 Demo: David early M1',
           'Verified early in milestone 1.', 3, '2026-11-11 23:59:59', @alex_id, '2026-11-06 10:00:00'
    UNION ALL SELECT @team_id, @milestone2_id, @alex_id, 'F14/F15 Demo: Alex early M2',
           'Verified early in milestone 2.', 1, '2026-11-21 23:59:59', @brian_id, '2026-11-15 10:00:00'
    UNION ALL SELECT @team_id, @milestone2_id, @alex_id, 'F14/F15 Demo: Alex rush M2',
           'Verified in the final 20% of milestone 2.', 4, '2026-11-21 23:59:59', @brian_id, '2026-11-20 10:00:00'
    UNION ALL SELECT @team_id, @milestone2_id, @brian_id, 'F14/F15 Demo: Brian early M2',
           'Verified early in milestone 2.', 2, '2026-11-21 23:59:59', @alex_id, '2026-11-15 11:00:00'
    UNION ALL SELECT @team_id, @milestone2_id, @brian_id, 'F14/F15 Demo: Brian rush M2',
           'Verified in the final 20% of milestone 2.', 2, '2026-11-21 23:59:59', @alex_id, '2026-11-20 11:00:00'
    UNION ALL SELECT @team_id, @milestone2_id, @clara_id, 'F14/F15 Demo: Clara early M2',
           'Verified early in milestone 2.', 3, '2026-11-21 23:59:59', @alex_id, '2026-11-17 10:00:00'
) AS `demo`
WHERE `demo`.`team_id` IS NOT NULL
  AND `demo`.`assignee_id` IS NOT NULL
  AND `demo`.`verified_by` IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM `tasks` AS `existing`
      WHERE `existing`.`team_id` = `demo`.`team_id` AND `existing`.`title` = `demo`.`title`
  );

INSERT INTO `time_logs`
    (`user_id`, `task_id`, `start_time`, `end_time`, `duration_minutes`, `description`,
     `has_evidence`, `status`, `approved_by`, `approved_at`, `plausibility_flag`)
SELECT `demo`.`user_id`, `demo`.`task_id`, `demo`.`start_time`,
       DATE_ADD(`demo`.`start_time`, INTERVAL `demo`.`duration_minutes` MINUTE),
       `demo`.`duration_minutes`, `demo`.`description`, 0, `demo`.`status`,
       IF(`demo`.`status` = 'approved', @instructor_id, NULL),
       IF(`demo`.`status` = 'approved', DATE_ADD(`demo`.`start_time`, INTERVAL 1 HOUR), NULL),
       0
FROM (
    SELECT @alex_id AS `user_id`,
           (SELECT `id` FROM `tasks` WHERE `team_id` = @team_id AND `title` = 'F14/F15 Demo: Alex early M1' LIMIT 1) AS `task_id`,
           '2026-11-04 11:00:00' AS `start_time`, 180 AS `duration_minutes`,
           'Demo approved hours: Alex early M1' AS `description`, 'approved' AS `status`
    UNION ALL SELECT @alex_id,
           (SELECT `id` FROM `tasks` WHERE `team_id` = @team_id AND `title` = 'F14/F15 Demo: Alex rush M1' LIMIT 1),
           '2026-11-10 12:00:00', 120, 'Demo approved hours: Alex rush M1', 'approved'
    UNION ALL SELECT @brian_id,
           (SELECT `id` FROM `tasks` WHERE `team_id` = @team_id AND `title` = 'F14/F15 Demo: Brian early M1' LIMIT 1),
           '2026-11-05 12:00:00', 90, 'Demo approved hours: Brian early M1', 'approved'
    UNION ALL SELECT @brian_id,
           (SELECT `id` FROM `tasks` WHERE `team_id` = @team_id AND `title` = 'F14/F15 Demo: Brian rush M1' LIMIT 1),
           '2026-11-10 13:00:00', 240, 'Demo pending hours: Brian rush M1', 'pending'
    UNION ALL SELECT @alex_id,
           (SELECT `id` FROM `tasks` WHERE `team_id` = @team_id AND `title` = 'F14/F15 Demo: Alex early M2' LIMIT 1),
           '2026-11-15 12:00:00', 60, 'Demo approved hours: Alex early M2', 'approved'
    UNION ALL SELECT @alex_id,
           (SELECT `id` FROM `tasks` WHERE `team_id` = @team_id AND `title` = 'F14/F15 Demo: Alex rush M2' LIMIT 1),
           '2026-11-20 12:00:00', 240, 'Demo approved hours: Alex rush M2', 'approved'
    UNION ALL SELECT @brian_id,
           (SELECT `id` FROM `tasks` WHERE `team_id` = @team_id AND `title` = 'F14/F15 Demo: Brian rush M2' LIMIT 1),
           '2026-11-20 13:00:00', 120, 'Demo approved hours: Brian rush M2', 'approved'
    UNION ALL SELECT @clara_id,
           (SELECT `id` FROM `tasks` WHERE `team_id` = @team_id AND `title` = 'F14/F15 Demo: Clara early M2' LIMIT 1),
           '2026-11-17 12:00:00', 90, 'Demo approved hours: Clara early M2', 'approved'
) AS `demo`
WHERE `demo`.`user_id` IS NOT NULL
  AND `demo`.`task_id` IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM `time_logs` AS `existing`
      WHERE `existing`.`task_id` = `demo`.`task_id`
        AND `existing`.`user_id` = `demo`.`user_id`
        AND `existing`.`description` = `demo`.`description`
  );

INSERT INTO `evidence_files`
    (`task_id`, `uploader_id`, `file_name`, `file_path`, `file_size_bytes`, `mime_type`,
     `version`, `sha256_hash`, `notes`, `created_at`)
SELECT `demo`.`task_id`, `demo`.`uploader_id`, `demo`.`file_name`, `demo`.`file_path`,
       128, 'text/plain', 1, SHA2('FairShare F14/F15 demonstration evidence', 256),
       'Sample evidence metadata for analytics demonstration.', `demo`.`created_at`
FROM (
    SELECT (SELECT `id` FROM `tasks` WHERE `team_id` = @team_id AND `title` = 'F14/F15 Demo: Alex rush M1' LIMIT 1) AS `task_id`,
           @alex_id AS `uploader_id`, 'f14f15-alex-m1.txt' AS `file_name`,
           'demo/f14f15-alex-m1.txt' AS `file_path`, '2026-11-10 14:00:00' AS `created_at`
    UNION ALL SELECT
           (SELECT `id` FROM `tasks` WHERE `team_id` = @team_id AND `title` = 'F14/F15 Demo: Brian early M1' LIMIT 1),
           @brian_id, 'f14f15-brian-m1.txt', 'demo/f14f15-brian-m1.txt', '2026-11-05 14:00:00'
    UNION ALL SELECT
           (SELECT `id` FROM `tasks` WHERE `team_id` = @team_id AND `title` = 'F14/F15 Demo: Alex rush M2' LIMIT 1),
           @alex_id, 'f14f15-alex-m2.txt', 'demo/f14f15-alex-m2.txt', '2026-11-20 14:00:00'
    UNION ALL SELECT
           (SELECT `id` FROM `tasks` WHERE `team_id` = @team_id AND `title` = 'F14/F15 Demo: Clara early M2' LIMIT 1),
           @clara_id, 'f14f15-clara-m2.txt', 'demo/f14f15-clara-m2.txt', '2026-11-17 14:00:00'
) AS `demo`
WHERE `demo`.`task_id` IS NOT NULL
  AND `demo`.`uploader_id` IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM `evidence_files` AS `existing`
      WHERE `existing`.`task_id` = `demo`.`task_id`
        AND `existing`.`uploader_id` = `demo`.`uploader_id`
        AND `existing`.`file_name` = `demo`.`file_name`
  );

INSERT INTO `meetings`
    (`team_id`, `title`, `agenda`, `minutes`, `check_in_code`, `code_expires_at`, `starts_at`)
SELECT @team_id, 'F14/F15 Demo Meeting 1', 'Sample attendance for the first analytics interval.',
       'Demo attendance recorded for F14/F15 metrics.', 'ANL1DEMO', '2027-01-01 00:00:00', '2026-11-05 15:00:00'
WHERE @team_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM `meetings` WHERE `team_id` = @team_id AND `title` = 'F14/F15 Demo Meeting 1'
  );

INSERT INTO `meetings`
    (`team_id`, `title`, `agenda`, `minutes`, `check_in_code`, `code_expires_at`, `starts_at`)
SELECT @team_id, 'F14/F15 Demo Meeting 2', 'Sample attendance for the second analytics interval.',
       'Demo attendance recorded for F14/F15 metrics.', 'ANL2DEMO', '2027-01-01 00:00:00', '2026-11-15 15:00:00'
WHERE @team_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM `meetings` WHERE `team_id` = @team_id AND `title` = 'F14/F15 Demo Meeting 2'
  );

SET @meeting1_id := (
    SELECT `id` FROM `meetings`
    WHERE `team_id` = @team_id AND `title` = 'F14/F15 Demo Meeting 1'
    ORDER BY `id` LIMIT 1
);
SET @meeting2_id := (
    SELECT `id` FROM `meetings`
    WHERE `team_id` = @team_id AND `title` = 'F14/F15 Demo Meeting 2'
    ORDER BY `id` LIMIT 1
);

INSERT INTO `meeting_attendances` (`meeting_id`, `user_id`, `check_in_time`, `status`) VALUES
    (@meeting1_id, @alex_id, '2026-11-05 15:05:00', 'present'),
    (@meeting1_id, @brian_id, '2026-11-05 15:06:00', 'present'),
    (@meeting1_id, @clara_id, '2026-11-05 15:00:00', 'absent'),
    (@meeting1_id, @david_id, '2026-11-05 15:08:00', 'late'),
    (@meeting2_id, @alex_id, '2026-11-15 15:05:00', 'present'),
    (@meeting2_id, @brian_id, '2026-11-15 15:06:00', 'present'),
    (@meeting2_id, @clara_id, '2026-11-15 15:12:00', 'late'),
    (@meeting2_id, @david_id, '2026-11-15 15:00:00', 'absent')
ON DUPLICATE KEY UPDATE
    `check_in_time` = VALUES(`check_in_time`),
    `status` = VALUES(`status`);

-- Login accounts/password are provided by the base seed: password123.
