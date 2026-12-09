<?php
// app/helpers/mail_helper.php

/**
 * إعدادات البريد (SMTP)
 * لتفعيل الإرسال الحقيقي من Gmail:
 * 1) فعّل التحقق بخطوتين في حساب Gmail
 * 2) أنشئ كلمة مرور تطبيقات (App Password) مكونة من 16 حرف
 * 3) حط إيميلك وكلمة مرور التطبيق هنا وغيّر enabled إلى true
 */
function mail_config(): array
{
  return [
    'enabled'    => false, // غيّرها إلى true بعد إدخال بيانات SMTP
    'host'       => 'smtp.gmail.com',
    'port'       => 587,   // 587 (TLS) أو 465 (SSL)
    'encryption' => 'tls', // 'tls' أو 'ssl'
    'username'   => 'your_email@gmail.com',
    'password'   => 'xxxx xxxx xxxx xxxx', // App Password (16 حرف)
    'from_email' => 'your_email@gmail.com',
    'from_name'  => 'نظام إدارة العهد والأصول التقنية',
  ];
}

/**
 * إرسال إيميل HTML عبر SMTP (بدون مكتبات خارجية)
 * ترجع ['ok' => bool, 'error' => string]
 */
function send_html_email(string $to, string $subject, string $htmlBody): array
{
  $cfg = mail_config();

  if (empty($cfg['enabled'])) {
    return ['ok' => false, 'error' => 'إعدادات SMTP غير مفعّلة بعد في app/helpers/mail_helper.php'];
  }

  $host       = (string)$cfg['host'];
  $port       = (int)$cfg['port'];
  $encryption = strtolower((string)$cfg['encryption']);
  $user       = (string)$cfg['username'];
  $pass       = str_replace(' ', '', (string)$cfg['password']);
  $fromEmail  = (string)($cfg['from_email'] ?: $user);
  $fromName   = (string)$cfg['from_name'];

  $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
  $ctx = stream_context_create([
    'ssl' => [
      'verify_peer'      => false,
      'verify_peer_name' => false,
    ],
  ]);

  $fp = @stream_socket_client($remote, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
  if (!$fp) {
    return ['ok' => false, 'error' => "فشل الاتصال بخادم البريد: {$errstr} ({$errno})"];
  }

  stream_set_timeout($fp, 12);

  $read = function () use ($fp): string {
    $resp = '';
    while (($line = fgets($fp, 515)) !== false) {
      $resp .= $line;
      if (isset($line[3]) && $line[3] === ' ') break;
    }
    return $resp;
  };

  $cmd = function (string $command, array $expectCodes) use ($fp, $read): array {
    fwrite($fp, $command . "\r\n");
    $resp = $read();
    $code = (int)substr($resp, 0, 3);
    if (!in_array($code, $expectCodes, true)) {
      return [false, trim($resp)];
    }
    return [true, trim($resp)];
  };

  // ترحيب الخادم
  $banner = $read();
  if ((int)substr($banner, 0, 3) !== 220) {
    fclose($fp);
    return ['ok' => false, 'error' => 'رد غير متوقع من خادم البريد: ' . trim($banner)];
  }

  $domain = $_SERVER['HTTP_HOST'] ?? 'localhost';
  [$ok, $msg] = $cmd("EHLO {$domain}", [250]);
  if (!$ok) { fclose($fp); return ['ok' => false, 'error' => $msg]; }

  // تفعيل TLS على المنفذ 587
  if ($encryption === 'tls') {
    [$ok, $msg] = $cmd('STARTTLS', [220]);
    if (!$ok) { fclose($fp); return ['ok' => false, 'error' => $msg]; }

    if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
      fclose($fp);
      return ['ok' => false, 'error' => 'فشل تفعيل تشفير TLS (تأكد من تفعيل extension=openssl في php.ini)'];
    }

    [$ok, $msg] = $cmd("EHLO {$domain}", [250]);
    if (!$ok) { fclose($fp); return ['ok' => false, 'error' => $msg]; }
  }

  // المصادقة
  [$ok, $msg] = $cmd('AUTH LOGIN', [334]);
  if (!$ok) { fclose($fp); return ['ok' => false, 'error' => $msg]; }

  [$ok, $msg] = $cmd(base64_encode($user), [334]);
  if (!$ok) { fclose($fp); return ['ok' => false, 'error' => $msg]; }

  [$ok, $msg] = $cmd(base64_encode($pass), [235]);
  if (!$ok) { fclose($fp); return ['ok' => false, 'error' => 'فشل تسجيل الدخول للبريد (تأكد من App Password): ' . $msg]; }

  // إرسال الرسالة
  [$ok, $msg] = $cmd("MAIL FROM:<{$fromEmail}>", [250]);
  if (!$ok) { fclose($fp); return ['ok' => false, 'error' => $msg]; }

  [$ok, $msg] = $cmd("RCPT TO:<{$to}>", [250, 251]);
  if (!$ok) { fclose($fp); return ['ok' => false, 'error' => $msg]; }

  [$ok, $msg] = $cmd('DATA', [354]);
  if (!$ok) { fclose($fp); return ['ok' => false, 'error' => $msg]; }

  $encSubject  = '=?UTF-8?B?' . base64_encode($subject) . '?=';
  $encFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';

  $headers  = "Date: " . date('r') . "\r\n";
  $headers .= "From: {$encFromName} <{$fromEmail}>\r\n";
  $headers .= "To: <{$to}>\r\n";
  $headers .= "Subject: {$encSubject}\r\n";
  $headers .= "MIME-Version: 1.0\r\n";
  $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
  $headers .= "Content-Transfer-Encoding: base64\r\n\r\n";

  $payload = $headers . chunk_split(base64_encode($htmlBody)) . "\r\n.";
  [$ok, $msg] = $cmd($payload, [250]);

  $cmd('QUIT', [221, 250]);
  fclose($fp);

  return $ok ? ['ok' => true, 'error' => ''] : ['ok' => false, 'error' => $msg];
}

/**
 * قالب إيميل الموافقة على الحساب
 */
function send_approval_email(string $toEmail, string $userName, string $role): array
{
  $roleAr = ($role === 'manager') ? 'مدير (Manager)' : 'موظف (User)';

  $loginUrl = defined('URLROOT') && URLROOT
    ? rtrim(URLROOT, '/') . '/index.php?page=login'
    : 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/it_inventory/public/index.php?page=login';

  $safeName = htmlspecialchars($userName, ENT_QUOTES, 'UTF-8');
  $safeRole = htmlspecialchars($roleAr, ENT_QUOTES, 'UTF-8');
  $safeUrl  = htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8');

  $subject = 'تم تفعيل حسابك في نظام إدارة العهد والأصول التقنية';

  $html = '
  <!DOCTYPE html>
  <html lang="ar" dir="rtl">
  <body style="margin:0;padding:24px;background:#111114;font-family:Tahoma,Arial,sans-serif;color:#F4F4F7;direction:rtl;">
    <div style="max-width:520px;margin:0 auto;background:#18181C;border:1px solid #2A2A32;border-radius:18px;overflow:hidden;">
      <div style="height:4px;background:linear-gradient(90deg,#FF9A5A,#FF4690,#8A3FFC);"></div>
      <div style="padding:28px 26px;">
        <h2 style="margin:0 0 12px;color:#FFFFFF;font-size:20px;">أهلاً بك، ' . $safeName . '</h2>
        <p style="margin:0 0 16px;color:#C5C5D2;line-height:1.8;font-size:14px;">
          تمت الموافقة على طلب تسجيلك وتفعيل حسابك بنجاح في <strong style="color:#FFFFFF;">نظام إدارة العهد والأصول التقنية</strong>.
        </p>
        <div style="background:#212127;border-radius:12px;padding:14px 16px;margin-bottom:22px;font-size:14px;">
          <div style="color:#8E8E9B;margin-bottom:4px;">الصلاحية الممنوحة لحسابك:</div>
          <div style="color:#8B7CFF;font-weight:bold;font-size:15px;">' . $safeRole . '</div>
        </div>
        <a href="' . $safeUrl . '" style="display:inline-block;background:#7463F6;color:#FFFFFF;text-decoration:none;padding:12px 24px;border-radius:10px;font-weight:bold;font-size:14px;">
          تسجيل الدخول الآن
        </a>
        <p style="margin:22px 0 0;color:#8E8E9B;font-size:12px;">
          يمكنك الدخول باستخدام بريدك الإلكتروني وكلمة المرور التي أدخلتها وقت التسجيل.
        </p>
      </div>
    </div>
  </body>
  </html>';

  return send_html_email($toEmail, $subject, $html);
}