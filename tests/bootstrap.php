<?php

// Load every validator. No database, session or web server is needed.
foreach (glob(__DIR__ . '/../includes/validation/*.php') as $file) {
    require_once $file;
}
