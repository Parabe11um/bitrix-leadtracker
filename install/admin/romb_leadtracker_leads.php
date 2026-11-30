<?php

// ROMB LeadTracker — installed admin entry point.

define('ROMB_LEADTRACKER_ADMIN_ENTRY', true);

require $_SERVER['DOCUMENT_ROOT']
    . '/local/modules/romb.leadtracker/admin/leads.php';
