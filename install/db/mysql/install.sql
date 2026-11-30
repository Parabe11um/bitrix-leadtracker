CREATE TABLE b_romb_leadtracker_lead
(
    ID INT UNSIGNED NOT NULL AUTO_INCREMENT,

    CODE CHAR(25)
        CHARACTER SET ascii
        COLLATE ascii_bin
        NOT NULL,

    RESULT_ID INT UNSIGNED NOT NULL,

    WEBFORM_ID INT UNSIGNED NOT NULL,

    DATE_CREATED DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    STATUS_ID TINYINT UNSIGNED NOT NULL DEFAULT 0,

    IP VARCHAR(45)
        CHARACTER SET ascii
        NOT NULL DEFAULT '',

    PRIMARY KEY (ID),

    UNIQUE KEY ux_romb_leadtracker_code (CODE),

    UNIQUE KEY ux_romb_leadtracker_result (RESULT_ID),

    KEY ix_romb_leadtracker_webform (WEBFORM_ID),

    KEY ix_romb_leadtracker_status_date
        (STATUS_ID, DATE_CREATED),

    CONSTRAINT chk_romb_leadtracker_status
        CHECK (STATUS_ID IN (0, 1))

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
