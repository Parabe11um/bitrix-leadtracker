<?php

// ROMB LeadTracker — installed public entry point.

define('ROMB_LEADTRACKER_PUBLIC_ENTRY', true);

require $_SERVER['DOCUMENT_ROOT']
    . '/local/modules/romb.leadtracker/public/status.php';
