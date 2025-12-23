<?php
/**
 * Plugin Name: Media Metadata Injector
 * Plugin URI: https://github.com/TABARC-Code/
 * Description: Automatically injects IPTC/EXIF metadata (title, description, keywords, GPS, copyright, etc.) into all WordPress media uploads. Can also retroactively update existing images.
 * Version: 2.0.0.1
 * Author: TABARC-Code
 * Author URI: https://github.com/TABARC-Code/
 * License: GPL2
 */

/*
 * Maintainer notes (TABARC-Code):
 * - This plugin touches uploads and attachment fields. Keep it boring.
 * - Admin actions must be capability-checked and nonce-protected (CSRF isn’t theoretical).
 * - Bulk runs are batch + cron-based. If your host disables cron, you’ll need WP-CLI.
 */

/**
 * ================================
 * Maintainer Notes (TABARC-Code)
 * ================================
 * - This plugin solves the problem of untagged images in WordPress by injecting metadata.
 * - Metadata values are currently generic placeholders, users should customize them.
 * - If ExifTool is available, metadata is written directly into the file.
 * - If not, fallback saves metadata in WordPress attachment meta only.
 * - ExifTool installation (server-side requirement):
 *   - Debian/Ubuntu: `apt install libimage-exiftool-perl`
 *   - CentOS/Alma/Rocky: `yum install perl-Image-ExifTool`
 *   - Verify: `exiftool -ver`
 *   - If blocked, metadata injection falls back silently.
 * - Future ideas:
 *   - Admin UI for custom metadata values.
 *   - Cron jobs for periodic re-tagging.
 *   - Error notices if exiftool is missing.
 *   - Integration with SEO plugins.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Media_MetaInjector {

    private $metadata = [
        'title'       => 'Your Business – Media Hub',
        'description' => 'Generic description here. Customize in plugin code or future settings page.',
        'keywords'    => 'Keyword1, Keyword2, Keyword3',
        'creator'     => 'Your Business or Name',
        'copyright'   => '© Your Business 2025. All rights reserved.',
        'credit'      => 'Your Business Credit Line',
        'source'      => 'https://yourwebsite.com',
        'email'       => 'contact@yourwebsite.com',
        'phone'       => '+00 0000 000000',
        'address'     => 'Your Address Here',
        'latitude'    => '00.0000',
        'longitude'   => '0.0000',
        'altitude'    => '0'
    ];

    public function __construct() {
        // Cron hook for bulk processing. WP-Cron is best-effort; so are most shared hosts.
        add_action('mmi_process_bulk_batch', [$this, 'process_bulk_batch']);

        add_filter('wp_generate_attachment_metadata', [$this, 'inject_metadata'], 10, 2);
        add_action('admin_menu', [$this, 'add_admin_page']);
    }

    public function inject_metadata($metadata, $attachment_id) {
        $file_path = get_attached_file($attachment_id);

        if ($this->is_image($file_path)) {
            $this->write_metadata($file_path, $attachment_id);
        }

        return $metadata;
    }

    private function is_image($file) {
        $mime = mime_content_type($file);
        return strpos($mime, 'image/') === 0;
    }

    private function write_metadata($file_path, $attachment_id) {
        if (shell_exec("which exiftool")) {
            $cmd = "exiftool -overwrite_original \\
                -Title=\"{$this->metadata['title']}\" \\
                -Description=\"{$this->metadata['description']}\" \\
                -Keywords=\"{$this->metadata['keywords']}\" \\
                -Creator=\"{$this->metadata['creator']}\" \\
                -Copyright=\"{$this->metadata['copyright']}\" \\
                -Credit=\"{$this->metadata['credit']}\" \\
                -Source=\"{$this->metadata['source']}\" \\
                -ContactEmail=\"{$this->metadata['email']}\" \\
                -ContactPhone=\"{$this->metadata['phone']}\" \\
                -Address=\"{$this->metadata['address']}\" \\
                -GPSLatitude={$this->metadata['latitude']} \\
                -GPSLongitude={$this->metadata['longitude']} \\
                -GPSAltitude={$this->metadata['altitude']} \\
                \"$file_path\"";
            exec($cmd);
        } else {
            update_post_meta($attachment_id, '_media_metadata_injector', $this->metadata);
        }
    }

    public function add_admin_page() {
        add_management_page(
            'Inject Metadata to Existing Images',
            'Media Metadata Injector',
            'manage_options',
            'media-meta-injector',
            [$this, 'admin_page_html']
        );
    }

    \
public function admin_page_html() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'media-metadata-injector'));
        }

        if (!empty($_POST['mmi_action'])) {
            check_admin_referer('mmi_admin_action', '_mmi_nonce');

            $action = sanitize_key(wp_unslash($_POST['mmi_action']));

            if ($action === 'start_bulk') {
                $this->start_bulk_existing();
                echo '<div class="notice notice-success"><p>' . esc_html__('Bulk run started. This runs via WP-Cron.', 'media-metadata-injector') . '</p></div>';
            } elseif ($action === 'stop_bulk') {
                $this->stop_bulk_existing();
                echo '<div class="notice notice-warning"><p>' . esc_html__('Bulk run stopped.', 'media-metadata-injector') . '</p></div>';
            } elseif ($action === 'run_one_batch') {
                $this->process_bulk_batch();
                echo '<div class="notice notice-info"><p>' . esc_html__('Processed one batch.', 'media-metadata-injector') . '</p></div>';
            }
        }

        $status = $this->get_bulk_status();

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Media Metadata Injector', 'media-metadata-injector') . '</h1>';

        echo '<p>' . esc_html__('Bulk processing runs in small batches. This avoids timeouts and keeps the admin UI responsive.', 'media-metadata-injector') . '</p>';

        echo '<h2>' . esc_html__('Bulk status', 'media-metadata-injector') . '</h2>';
        echo '<ul>';
        echo '<li><strong>' . esc_html__('Running:', 'media-metadata-injector') . '</strong> ' . esc_html($status['running'] ? 'Yes' : 'No') . '</li>';
        echo '<li><strong>' . esc_html__('Processed:', 'media-metadata-injector') . '</strong> ' . esc_html((string) $status['processed']) . '</li>';
        echo '<li><strong>' . esc_html__('Total (approx):', 'media-metadata-injector') . '</strong> ' . esc_html((string) $status['total']) . '</li>';
        echo '</ul>';

        echo '<form method="post" style="display:inline-block; margin-right: 10px;">';
        wp_nonce_field('mmi_admin_action', '_mmi_nonce');
        echo '<input type="hidden" name="mmi_action" value="start_bulk" />';
        submit_button(__('Start Bulk Run', 'media-metadata-injector'), 'primary', 'submit', false);
        echo '</form>';

        echo '<form method="post" style="display:inline-block; margin-right: 10px;">';
        wp_nonce_field('mmi_admin_action', '_mmi_nonce');
        echo '<input type="hidden" name="mmi_action" value="stop_bulk" />';
        submit_button(__('Stop Bulk Run', 'media-metadata-injector'), 'secondary', 'submit', false);
        echo '</form>';

        echo '<form method="post" style="display:inline-block;">';
        wp_nonce_field('mmi_admin_action', '_mmi_nonce');
        echo '<input type="hidden" name="mmi_action" value="run_one_batch" />';
        submit_button(__('Run One Batch Now', 'media-metadata-injector'), 'secondary', 'submit', false);
        echo '</form>';

        echo '<hr />';
        echo '<p><em>' . esc_html__('If WP-Cron is disabled on your host, bulk runs will stall. That is a hosting choice, not a mystery.', 'media-metadata-injector') . '</em></p>';
        echo '</div>';
    }


    private \
function inject_all_existing() {
        // Legacy method name retained. The old behaviour was “load everything and pray”.
        // Now it starts the safe, boring batch runner instead.
        $this->start_bulk_existing();
    }

    private function bulk_option_key(): string {
        return 'mmi_bulk_status';
    }

    private function get_bulk_status(): array {
        $status = get_option($this->bulk_option_key(), []);
        if (!is_array($status)) {
            $status = [];
        }
        $defaults = [
            'running' => false,
            'offset' => 0,
            'processed' => 0,
            'total' => 0,
            'batch_size' => 50,
            'last_run' => 0,
        ];
        return wp_parse_args($status, $defaults);
    }

    private function save_bulk_status(array $status): void {
        update_option($this->bulk_option_key(), $status, false);
    }

    private function start_bulk_existing(): void {
        $status = $this->get_bulk_status();
        $status['running'] = true;
        $status['offset'] = 0;
        $status['processed'] = 0;
        $status['last_run'] = time();

        // Approximate total count. Close enough for an admin progress line.
        $q = new \WP_Query([
            'post_type' => 'attachment',
            'post_mime_type' => 'image',
            'posts_per_page' => 1,
            'fields' => 'ids',
        ]);
        $status['total'] = (int) ($q->found_posts ?? 0);

        $this->save_bulk_status($status);

        if (!wp_next_scheduled('mmi_process_bulk_batch')) {
            wp_schedule_single_event(time() + 5, 'mmi_process_bulk_batch');
        }
    }

    private function stop_bulk_existing(): void {
        $status = $this->get_bulk_status();
        $status['running'] = false;
        $this->save_bulk_status($status);

        wp_clear_scheduled_hook('mmi_process_bulk_batch');
    }

    public function process_bulk_batch(): void {
        $status = $this->get_bulk_status();
        if (empty($status['running'])) {
            return;
        }

        $batch_size = max(1, min(200, (int) $status['batch_size']));
        $offset = max(0, (int) $status['offset']);

        $args = [
            'post_type'      => 'attachment',
            'post_mime_type' => 'image',
            'posts_per_page' => $batch_size,
            'offset'         => $offset,
            'orderby'        => 'ID',
            'order'          => 'ASC',
            'fields'         => 'ids',
        ];

        $ids = get_posts($args);
        if (empty($ids)) {
            $status['running'] = false;
            $this->save_bulk_status($status);
            return;
        }

        foreach ($ids as $id) {
            $file_path = get_attached_file($id);
            if ($file_path && $this->is_image($file_path)) {
                $this->write_metadata($file_path, $id);
            }
            $status['processed']++;
        }

        $status['offset'] = $offset + $batch_size;
        $status['last_run'] = time();
        $this->save_bulk_status($status);

        // Schedule the next batch. If this never fires, blame your host, not physics.
        wp_schedule_single_event(time() + 10, 'mmi_process_bulk_batch');
    }

}

new Media_MetaInjector();

if (!function_exists('get_attachment_id_from_file')) {
    function get_attachment_id_from_file($file_path) {
        global $wpdb;
        $attachment_id = $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM $wpdb->postmeta WHERE meta_value = %s",
            $file_path
        ));
        return $attachment_id;
    }
}
?>
