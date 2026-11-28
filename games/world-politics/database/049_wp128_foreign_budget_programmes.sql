CREATE TABLE wp_foreign_budget_programmes (
 world_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 country_code CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 programme VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 selected_on DATE NOT NULL,
 generation INT UNSIGNED NOT NULL,
 PRIMARY KEY(world_id,country_code),
 FOREIGN KEY(world_id,country_code) REFERENCES wp_universe_slots(world_id,country_code)
) ENGINE=InnoDB;
