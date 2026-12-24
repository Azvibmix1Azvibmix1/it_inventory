<?php
// قالب نموذج التقرير الرسمي: شعار الجامعة يميناً، الإدارة يساراً،
// عنوان متوسط، جداول بخلايا تسمية زرقاء فاتحة وحدود سوداء،
// عناوين أقسام رمادية، جدول توقيع، وتذييل أزرق ببيانات التواصل.
if (!function_exists('officialPrintHeader')) {
    function officialPrintStyle(): string
    {
        static $done = false;
        if ($done) return '';
        $done = true;
        return '<style>'
            . '.official-print-head,.official-print-foot{font-family:Cairo,Tahoma,Arial,sans-serif;color:#000}'
            . '.official-print-head{margin-bottom:12px}'
            . '.oph-top{display:flex;justify-content:space-between;align-items:flex-start;gap:18px}'
            . '.oph-logo{text-align:center;min-width:150px}'
            . '.oph-logo img{max-height:82px;max-width:190px;object-fit:contain}'
            . '.oph-logo .oph-uni{font-size:16pt;font-weight:800;color:#14506e;line-height:1.25}'
            . '.oph-logo .oph-uni-en{font-size:9.5pt;color:#14506e;direction:ltr}'
            . '.oph-dept{color:#14506e;border-inline-start:2px solid #7fc4e8;padding-inline-start:12px;margin-top:10px}'
            . '.oph-dept .oph-dept-ar{font-size:13pt;font-weight:800}'
            . '.oph-dept .oph-dept-en{font-size:9.5pt;direction:ltr;text-align:left}'
            . '.oph-title{text-align:center;font-size:16pt;font-weight:700;margin:14px 0 12px}'
            . '.oph-table,.oph-sign{width:100%;border-collapse:collapse;font-size:11pt}'
            . '.oph-table td,.oph-table th,.oph-sign td{border:1.5px solid #000;padding:6px 10px;vertical-align:middle}'
            . '.oph-label{background:#dcebf7;font-weight:600;white-space:nowrap;width:16%}'
            . '.oph-section{display:inline-block;background:#d9d9d9;border:1.5px solid #000;font-size:13pt;font-weight:700;padding:4px 42px;margin:14px 0 0}'
            . '.official-print-foot{margin-top:22px}'
            . '.oph-blue{background:#0d3d5c;color:#fff;padding:10px 14px;display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;font-size:9.5pt}'
            . '.oph-blue .oph-contact{direction:ltr;text-align:left}'
            . '@media screen{.official-print-head:not(.oph-always),.official-print-foot:not(.oph-always){display:none}}'
            . '@media print{.official-print-head,.official-print-foot{display:block !important}'
            . 'table{border-collapse:collapse}table th{background:#dcebf7 !important;-webkit-print-color-adjust:exact;print-color-adjust:exact}'
            . 'table th,table td{border:1px solid #000 !important}'
            . '.oph-label,.oph-section,.oph-blue{-webkit-print-color-adjust:exact;print-color-adjust:exact}}'
            . '</style>';
    }

    function officialPrintHeader(string $title, string $ref = '', array $meta = [], bool $always = false): void
    {
        $esc = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $ref = $ref !== '' ? $ref : 'UJ-RPT-' . date('Ymd');
        $logoUrl = function_exists('siteLogoUrl') ? siteLogoUrl() : null;
        $siteName = function_exists('siteName') ? trim((string)siteName()) : '';
        $meta = array_values(array_filter(array_map(fn($m) => trim((string)$m), $meta), fn($m) => $m !== ''));
        echo officialPrintStyle();
        echo '<div class="official-print-head' . ($always ? ' oph-always' : '') . '" dir="rtl">';
        echo '<div class="oph-top">';
        echo '<div class="oph-logo">';
        if ($logoUrl) {
            echo '<img src="' . $esc($logoUrl) . '" alt="' . $esc($siteName) . '">';
        }
        echo '<div class="oph-uni">' . $esc(t('print_template_university')) . '</div>'
            . '<div class="oph-uni-en">' . $esc(t('print_template_university_alt')) . '</div></div>';
        echo '<div class="oph-dept"><div class="oph-dept-ar">' . $esc(t('print_template_department')) . '</div>'
            . '<div class="oph-dept-en">' . $esc(t('print_template_department_alt')) . '</div></div>';
        echo '</div>';
        if (trim($title) !== '') {
            echo '<div class="oph-title">' . $esc($title) . '</div>';
        }
        echo '<table class="oph-table"><tr>'
            . '<td class="oph-label">' . $esc(t('print_template_entity')) . '</td><td>' . $esc(t('print_template_department')) . '</td>'
            . '<td class="oph-label">' . $esc(t('reports_reference')) . '</td><td dir="ltr" style="text-align:right">' . $esc($ref) . '</td></tr>'
            . '<tr><td class="oph-label">' . $esc(t('reports_issue_date')) . '</td><td>' . $esc(date('Y-m-d')) . '</td>'
            . '<td class="oph-label">' . $esc(t('print_template_details')) . '</td><td>' . $esc(implode(' | ', $meta)) . '</td></tr></table>';
        echo '</div>';
    }

    function officialPrintFooter(bool $always = false): void
    {
        $esc = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        echo officialPrintStyle();
        echo '<div class="official-print-foot' . ($always ? ' oph-always' : '') . '" dir="rtl">';
        echo '<table class="oph-sign">'
            . '<tr><td class="oph-label">' . $esc(t('print_template_technician')) . '</td><td></td>'
            . '<td class="oph-label">' . $esc(t('print_template_signature')) . '</td><td></td>'
            . '<td class="oph-label">' . $esc(t('print_template_date')) . '</td><td></td></tr>'
            . '<tr><td class="oph-label">' . $esc(t('print_template_department')) . '</td><td></td>'
            . '<td class="oph-label">' . $esc(t('print_template_signature')) . '</td><td></td>'
            . '<td class="oph-label">' . $esc(t('print_template_date')) . '</td><td></td></tr></table>';
        echo '<div class="oph-blue"><div><strong>' . $esc(t('print_template_kingdom')) . '</strong><br>'
            . '<span dir="ltr">' . $esc(t('print_template_kingdom_alt')) . '</span></div>'
            . '<div class="oph-contact">www.uj.edu.sa &nbsp;|&nbsp; info@uj.edu.sa &nbsp;|&nbsp; +966 12 2334444 &nbsp;|&nbsp; @uofjeddah</div></div>';
        echo '</div>';
    }
}
