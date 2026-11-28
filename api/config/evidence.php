<?php

declare(strict_types=1);

/*
 * Sprint 5.6: evidence retention and storage (see docs/policies/evidence-retention.md).
 * Providers must keep learner records for the period the QCTO and their Assessment Quality Partner require;
 * five years after the learner finishes is the default here. Confirm the period with the QCTO/AQP.
 */
return [
    // Workplace logbook photos are deleted this many years after the enrolment ends (the logbook entries stay).
    'logbook_photo_years' => (int) env('EVIDENCE_LOGBOOK_PHOTO_YEARS', 5),
    // Camera-check photos: days after the test result is final (Sprint 5.1c).
    'camera_photo_days' => 90,
    // Expired or replaced mentor links are removed after this many days.
    'mentor_link_days' => 90,
    // Photo storage per training provider, in megabytes (logbook and camera-check photos together).
    'quota_mb' => (int) env('EVIDENCE_QUOTA_MB', 5120),
];
