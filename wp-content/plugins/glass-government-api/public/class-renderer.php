<?php
if (!defined('ABSPATH')) {
    exit;
}

class GG_API_Renderer {
    public function render($display, $data, $meta) {
        $content = '';
        switch ($display) {
            case 'table':
                $content = $this->render_table($data);
                break;
            case 'csv':
                $content = $this->render_csv($data);
                break;
            case 'json':
            default:
                $content = $this->render_json($data);
                break;
        }

        $meta_html = $this->render_meta($meta);
        return '<div class="gg-api-output gg-api-' . esc_attr($display) . '">' . $content . '</div>' . $meta_html;
    }

    public function render_error($message, $meta = array()) {
        $content = '<div class="gg-api-error">' . esc_html($message) . '</div>';
        return $content . $this->render_meta($meta);
    }

    private function render_json($data) {
        if (is_string($data)) {
            $json = $data;
        } else {
            $json = wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        }
        return '<pre class="gg-api-pre">' . esc_html($json) . '</pre>';
    }

    private function render_csv($data) {
        if (!is_string($data)) {
            $data = gg_api_csv_from_array($data);
        }
        $data = $data === '' ? '(no data)' : $data;
        $stub = '<div class="gg-api-csv-stub">Download CSV (coming soon)</div>';
        return '<pre class="gg-api-pre">' . esc_html($data) . '</pre>' . $stub;
    }

    private function render_table($data) {
        if (is_string($data)) {
            return '<pre class="gg-api-pre">' . esc_html($data) . '</pre>';
        }
        if (is_object($data)) {
            $data = (array) $data;
        }
        if (!is_array($data)) {
            return '<pre class="gg-api-pre">' . esc_html(wp_json_encode($data)) . '</pre>';
        }

        $rows = array();
        if (gg_api_is_list($data)) {
            foreach ($data as $row) {
                if (is_object($row)) {
                    $row = (array) $row;
                }
                if (!is_array($row)) {
                    $row = array('value' => $row);
                }
                $rows[] = $row;
            }
        } else {
            $rows[] = $data;
        }

        if (empty($rows)) {
            return '<div class="gg-api-empty">No data.</div>';
        }

        $headers = array();
        foreach ($rows as $row) {
            foreach ($row as $key => $value) {
                if (!in_array($key, $headers, true)) {
                    $headers[] = $key;
                }
            }
        }

        $thead = '<tr>';
        foreach ($headers as $header) {
            $thead .= '<th>' . esc_html($header) . '</th>';
        }
        $thead .= '</tr>';

        $tbody = '';
        foreach ($rows as $row) {
            $tbody .= '<tr>';
            foreach ($headers as $header) {
                $value = $row[$header] ?? '';
                if (is_array($value) || is_object($value)) {
                    $value = wp_json_encode($value);
                }
                $tbody .= '<td>' . esc_html((string) $value) . '</td>';
            }
            $tbody .= '</tr>';
        }

        return '<table class="gg-api-table"><thead>' . $thead . '</thead><tbody>' . $tbody . '</tbody></table>';
    }

    private function render_meta($meta) {
        $meta = is_array($meta) ? $meta : array();
        $timestamp = 'n/a';

        if (!empty($meta['fetch']['fetched_at_utc'])) {
            $time = strtotime($meta['fetch']['fetched_at_utc']);
            if ($time) {
                $timestamp = date_i18n('Y-m-d H:i:s', $time);
            }
        } elseif (!empty($meta['fetched_at'])) {
            $timestamp = date_i18n('Y-m-d H:i:s', (int) $meta['fetched_at']);
        }

        $parts = array('Last updated: ' . $timestamp);
        if (!empty($meta['cache']['hit'])) {
            $parts[] = 'Cached';
        }
        if (!empty($meta['integrity']['state']) && $meta['integrity']['state'] === 'verified') {
            $parts[] = 'SHA256 verified';
        }

        return '<div class="gg-api-meta">' . esc_html(implode(' | ', $parts)) . '</div>';
    }
}
