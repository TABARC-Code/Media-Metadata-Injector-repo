<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// No user-facing settings. Just clean up the bulk-run bookkeeping.
delete_option('mmi_bulk_status');
