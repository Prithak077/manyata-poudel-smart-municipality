<?php
/**
 * Display blocks shared by the citizen and admin application pages.
 */

function render_detail_rows(array $rows): string
{
    $html = '<dl class="row detail-list mb-0">';
    foreach ($rows as $label => $value) {
        $html .= '<dt class="col-sm-5 col-lg-4">' . e($label) . '</dt><dd class="col-sm-7 col-lg-8">' . nl2br(e($value)) . '</dd>';
    }
    return $html . '</dl>';
}

function render_timeline(array $history): string
{
    if (!$history) {
        return '<p class="text-muted small mb-0">No history yet.</p>';
    }
    $colors = ['secondary' => '#6c757d', 'info' => '#0a7ea4', 'warning' => '#d39e00', 'success' => '#198754', 'danger' => '#dc3545'];
    $html = '<ul class="timeline">';
    foreach ($history as $h) {
        [$label, $color, $icon] = status_info($h['new_status']);
        $by = $h['changed_by_name'] ? e($h['changed_by_name']) . ($h['changed_by_role'] === 'admin' ? ' (office)' : '') : 'System';
        $html .= '<li><span class="dot" style="background:' . $colors[$color] . '"><i class="bi bi-' . $icon . '"></i></span>'
               . '<div class="fw-semibold">' . e($label) . '</div>'
               . '<div class="small text-muted">' . format_date($h['changed_at'], true) . ' &middot; ' . $by . '</div>'
               . ($h['remarks'] ? '<div class="small mt-1 p-2 bg-light rounded">' . nl2br(e($h['remarks'])) . '</div>' : '')
               . '</li>';
    }
    return $html . '</ul>';
}

function doc_icon(string $mime): string
{
    return $mime === 'application/pdf' ? 'file-earmark-pdf' : 'file-earmark-image';
}
