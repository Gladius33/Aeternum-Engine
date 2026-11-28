-- Foreign experimental score, independent of French career and FR managed cohorts.
CREATE TABLE wp_foreign_period_scores (
 world_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 country_code CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 generation INT UNSIGNED NOT NULL,
 cohort_sha CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 opening_index BIGINT UNSIGNED NOT NULL,
 opening_source_sha CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 latest_source_sha CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 through_day DATE NOT NULL,
 samples_json TEXT NOT NULL,
 samples_sha CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 elapsed_control_days INT UNSIGNED NOT NULL DEFAULT 0,
 gain_bps INT NOT NULL DEFAULT 0,
 score BIGINT UNSIGNED NOT NULL DEFAULT 0,
 eligible TINYINT UNSIGNED NOT NULL DEFAULT 1,
 PRIMARY KEY(world_id,country_code,generation),
 INDEX wp_foreign_score_cohort(cohort_sha,eligible,score),
 FOREIGN KEY(world_id,country_code,generation) REFERENCES wp_universe_control_periods(world_id,country_code,generation)
) ENGINE=InnoDB;
