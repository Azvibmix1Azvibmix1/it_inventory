<?php
// قالب نموذج التقرير الرسمي: شعار الجامعة يميناً، الإدارة يساراً،
// عنوان متوسط، جداول بخلايا تسمية زرقاء فاتحة وحدود سوداء،
// عناوين أقسام رمادية، جدول توقيع، وتذييل أزرق ببيانات التواصل.
if (!function_exists('officialPrintHeader')) {
    /**
     * خطوط التقارير والطباعة (طلب عبدالعزيز 2026-12-26، رتّبها حسب الأفضل):
     * العناوين Cairo Bold، قيم الجداول والحقول DIN Next LT Arabic،
     * نص الوصف والخطاب Traditional Arabic، التذييل DIN Next.
     * خطوط AL-Mohanad وAL-Hotham وMCS Taybah المرسلة بترميز قديم
     * (بدون حروف عربية يونيكود ولا GSUB) فلا تظهر في المتصفح،
     * لذلك لم تُركّب حتى لا تطلع مربعات.
     */
    function reportFontsStyle(bool $always = false): string
    {
        static $done = false;
        if ($done && !$always) return '';
        $done = true;
        $fontUrl = function (string $file): string {
            $path = 'fonts/' . $file;
            return function_exists('assetUrl') ? assetUrl($path) : '/' . $path;
        };
        $face = function (string $family, string $file, string $weight) use ($fontUrl): string {
            return "@font-face{font-family:'{$family}';src:url('"
                . htmlspecialchars($fontUrl($file), ENT_QUOTES, 'UTF-8')
                . "') format('truetype');font-weight:{$weight};font-style:normal;font-display:swap}";
        };
        return '<style>'
            . $face('Rafd Cairo', 'cairo-bold.ttf', '700')
            . $face('Rafd DIN', 'din-next-arabic-light.ttf', '300 400')
            . $face('Rafd Traditional', 'traditional-arabic.ttf', '400')
            . ($always ? '' : '@media print{')
            // جسم التقرير وقيم الجداول
            . 'body{font-family:\'Rafd DIN\',Tahoma,Arial,sans-serif}'
            . 'table td{font-family:\'Rafd DIN\',Tahoma,Arial,sans-serif}'
            // العناوين وعناوين الحقول والجداول والأقسام
            . 'h1,h2,h3,h4,h5,.oph-title,.oph-uni,.oph-dept-ar,.oph-section,.form-title,.form-section,.subject,.greeting,'
            . '.oph-label,.form-label,table th,.scope-title,.team-title,.campus-name{font-family:\'Rafd Cairo\',Tahoma,Arial,sans-serif;font-weight:700}'
            // نص الوصف والخطاب رسمي أكبر
            . '.body p,.rec-box,.desc-line,.scope p{font-family:\'Rafd Traditional\',\'Traditional Arabic\',Tahoma,serif;font-size:13.5pt;line-height:1.9}'
            // التذييل والنصوص الصغيرة
            . '.oph-blue,.blue-footer,.oph-uni-en,.oph-dept-en,.dept-en,.uni-en,.meta-line,.ref-line,.caption{font-family:\'Rafd DIN\',Tahoma,Arial,sans-serif}'
            . ($always ? '' : '}')
            . '</style>';
    }

    function officialPrintStyle(): string
    {
        static $done = false;
        if ($done) return '';
        $done = true;
        return reportFontsStyle() . '<style>'
            . '.official-print-head,.official-print-foot{font-family:\'Rafd DIN\',Tahoma,Arial,sans-serif;color:#000}'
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
            . '.oph-sign td{height:34px}.oph-sign .oph-label{width:auto}'
            . '.oph-sign col.c-name-label{width:24%}.oph-sign col.c-name{width:26%}.oph-sign col.c-sign-label{width:12%}.oph-sign col.c-sign{width:18%}.oph-sign col.c-date-label{width:10%}.oph-sign col.c-date{width:10%}'
            . '.oph-label{background:#dcebf7;font-weight:600;white-space:nowrap;width:16%}'
            . '.oph-section{display:inline-block;background:#d9d9d9;border:1.5px solid #000;font-size:13pt;font-weight:700;padding:4px 42px;margin:14px 0 0}'
            . '.official-print-foot{margin-top:22px}'
            . '.oph-blue{background:#0d3d5c;color:#fff;padding:10px 14px;display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;font-size:9.5pt}'
            . '.oph-blue .oph-contact{direction:ltr;text-align:left}'
            . '@media screen{.official-print-head:not(.oph-always),.official-print-foot:not(.oph-always){display:none}}'
            // الشريط الأزرق جزء من تدفق المستند بنهاية المحتوى، لا ثابتاً
            // أسفل الصفحة: الثابت كان يغطي آخر الصفوف (لقطة قطع الغيار
            // 2026-12-26) لأن صفحات القوائم العرضية لها @page مسماة
            // بهامش 10mm في app.css تلغي حجز الهامش السفلي هنا.
            . '@page{margin:12mm 10mm}'
            . '@page list-landscape{size:A4 landscape;margin:12mm 10mm}'
            . '@media print{.official-print-head,.official-print-foot{display:block !important}'
            . 'table{border-collapse:collapse}table th{background:#dcebf7 !important;-webkit-print-color-adjust:exact;print-color-adjust:exact}'
            . 'table th,table td{border:1px solid #000 !important}'
            . 'thead{display:table-header-group}tfoot{display:table-footer-group}'
            . 'tr{page-break-inside:avoid;break-inside:avoid}'
            . '.table-responsive{overflow:visible !important}'
            . '.oph-label,.oph-section,.oph-blue{-webkit-print-color-adjust:exact;print-color-adjust:exact}'
            . '.oph-blue{position:static;margin-top:14px}'
            . '.official-print-foot{page-break-inside:avoid;break-inside:avoid}'
            . '.oph-sign{page-break-inside:avoid;break-inside:avoid}}'
            . '</style>';
    }

    function officialPrintHeader(string $title, string $ref = '', array $meta = [], bool $always = false): void
    {
        $esc = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $ref = $ref !== '' ? $ref : 'UJ-RPT-' . date('Ymd');
        $logoUrl = function_exists('siteLogoUrl') ? siteLogoUrl() : null;
        $siteName = function_exists('siteName') ? trim((string)siteName()) : '';
        $today = date('Y-m-d');
        $meta = array_values(array_filter(array_map(fn($m) => trim((string)$m), $meta), function ($m) use ($today, $ref) {
            if ($m === '') return false;
            // لا نكرر تاريخ الإصدار أو الرقم المرجعي داخل خانة البيانات
            $bare = trim((string)preg_replace('/^[^:：]+[:：]\s*/u', '', $m));
            return $bare !== $today && $bare !== $ref && $m !== $today && $m !== $ref;
        }));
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

    // تذييل طباعات القوائم والجداول: إعداد (المستخدم الحالي وتوقيعه المحفوظ
    // وتاريخ الطباعة) + اعتماد الإدارة (خانة فارغة للتوقيع اليدوي).
    // التقارير الفنية والبلاغات والجولات لها جداول توقيعها الخاصة ولا تمر هنا.
    function officialPrintFooter(bool $always = false, string $preparedLabelKey = 'print_template_prepared'): void
    {
        $esc = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        // بوضع «عرض كمستخدم» المُعدّ الحقيقي هو المشرف المعايِن، لا صاحب الحساب المعروض
        $impersonator = (!empty($_SESSION['impersonator']) && is_array($_SESSION['impersonator']))
            ? $_SESSION['impersonator'] : null;
        $preparerId = (int)($impersonator['user_id'] ?? ($_SESSION['user_id'] ?? 0));
        $preparerName = trim((string)($impersonator['user_name'] ?? ($_SESSION['user_name'] ?? '')));
        $preparerSignature = '';
        if ($preparerId > 0 && function_exists('signatureDataUri') && function_exists('signatureImgHtml')) {
            $preparerSignature = signatureImgHtml(signatureDataUri($preparerId));
        }
        echo officialPrintStyle();
        echo '<div class="official-print-foot' . ($always ? ' oph-always' : '') . '" dir="rtl">';
        echo '<table class="oph-sign"><colgroup><col class="c-name-label"><col class="c-name"><col class="c-sign-label"><col class="c-sign"><col class="c-date-label"><col class="c-date"></colgroup>'
            . '<tr><td class="oph-label">' . $esc(t($preparedLabelKey)) . '</td><td>' . $esc($preparerName) . '</td>'
            . '<td class="oph-label">' . $esc(t('print_template_signature')) . '</td><td>' . $preparerSignature . '</td>'
            . '<td class="oph-label">' . $esc(t('print_template_date')) . '</td><td>' . $esc(date('Y-m-d')) . '</td></tr>'
            . '<tr><td class="oph-label">' . $esc(t('print_template_approval')) . '</td><td>' . $esc(t('print_template_department')) . '</td>'
            . '<td class="oph-label">' . $esc(t('print_template_signature')) . '</td><td></td>'
            . '<td class="oph-label">' . $esc(t('print_template_date')) . '</td><td></td></tr></table>';
        echo '<div class="oph-blue"><div><strong>' . $esc(t('print_template_kingdom')) . '</strong><br>'
            . '<span dir="ltr">' . $esc(t('print_template_kingdom_alt')) . '</span></div>'
            . '<div class="oph-contact">www.uj.edu.sa &nbsp;|&nbsp; info@uj.edu.sa &nbsp;|&nbsp; +966 12 2334444 &nbsp;|&nbsp; @uofjeddah</div></div>';
        echo '</div>';
    }
}
