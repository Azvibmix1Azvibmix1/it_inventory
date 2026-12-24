<?php
// قالب الطباعة الرسمي الموحد: ترويسة جامعة جدة + مرجع + تذييل، لكل تقارير الموقع.
if (!function_exists('officialPrintHeader')) {
    function officialPrintStyle(): string
    {
        static $done = false;
        if ($done) return '';
        $done = true;
        return '<style>'
            . '.official-print-head{font-family:Cairo,Tahoma,Arial,sans-serif;color:#000;margin-bottom:14px}'
            . '.official-print-head .oph-letterhead{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;border-bottom:3px double #000;padding-bottom:10px}'
            . '.official-print-head .oph-kingdom{font-size:10.5pt;font-weight:600}'
            . '.official-print-head .oph-university{font-size:17pt;font-weight:800;line-height:1.3}'
            . '.official-print-head .oph-department{font-size:11pt;font-weight:700}'
            . '.official-print-head .oph-logo{text-align:center}'
            . '.official-print-head .oph-logo img{max-height:68px;max-width:165px;object-fit:contain}'
            . '.official-print-head .oph-english{direction:ltr;text-align:left;font-size:9.5pt;line-height:1.5}'
            . '.official-print-head .oph-english .oph-university-en{font-size:13pt;font-weight:800}'
            . '.official-print-head .oph-ref{display:flex;justify-content:space-between;gap:12px;font-size:10pt;margin:8px 0 12px}'
            . '.official-print-head .oph-subject{font-size:13pt;font-weight:800;margin-bottom:4px}'
            . '.official-print-head .oph-subject span{text-decoration:underline;text-underline-offset:5px}'
            . '.official-print-head .oph-meta{font-size:10.5pt;color:#333}'
            . '.official-print-foot{border-top:1px solid #999;margin-top:28px;padding-top:8px;text-align:center;font-size:10pt;color:#333;font-family:Cairo,Tahoma,Arial,sans-serif}'
            . '@media screen{.official-print-head:not(.oph-always),.official-print-foot:not(.oph-always){display:none}}'
            . '@media print{.official-print-head,.official-print-foot{display:block !important}}'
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
        echo '<div class="oph-letterhead"><div>'
            . '<div class="oph-kingdom">' . $esc(t('print_template_kingdom')) . '</div>'
            . '<div class="oph-university">' . $esc(t('print_template_university')) . '</div>'
            . '<div class="oph-department">' . $esc(t('print_template_department')) . '</div></div>';
        if ($logoUrl) {
            echo '<div class="oph-logo"><img src="' . $esc($logoUrl) . '" alt="' . $esc($siteName) . '"></div>';
        }
        echo '<div class="oph-english"><div>' . $esc(t('print_template_kingdom_alt')) . '</div>'
            . '<div class="oph-university-en">' . $esc(t('print_template_university_alt')) . '</div>'
            . '<div>' . $esc(t('print_template_department_alt')) . '</div></div></div>';
        echo '<div class="oph-ref"><div><strong>' . $esc(t('reports_reference')) . '</strong> <span dir="ltr">' . $esc($ref) . '</span></div>'
            . '<div><strong>' . $esc(t('reports_issue_date')) . '</strong> ' . $esc(date('Y-m-d')) . '</div></div>';
        if (trim($title) !== '') {
            echo '<div class="oph-subject">' . $esc(t('print_template_subject')) . ' <span>' . $esc($title) . '</span></div>';
        }
        if ($meta !== []) {
            echo '<div class="oph-meta">' . implode(' &nbsp;|&nbsp; ', array_map($esc, $meta)) . '</div>';
        }
        echo '</div>';
    }

    function officialPrintFooter(bool $always = false): void
    {
        $esc = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $siteName = function_exists('siteName') ? trim((string)siteName()) : '';
        echo '<div class="official-print-foot' . ($always ? ' oph-always' : '') . '" dir="rtl">'
            . $esc(t('print_template_university')) . ' — ' . $esc(t('print_template_department'))
            . ($siteName !== '' ? ' &nbsp;|&nbsp; ' . $esc($siteName) : '')
            . '</div>';
    }
}
