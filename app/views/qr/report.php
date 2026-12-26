<?php
// صفحة بلاغ القاعة بالباركود: مستقلة تماماً، بدون قائمة جانبية أو أقسام ثانية
$step = (string)($data['step'] ?? 'email');
$room = $data['room'] ?? null;
$openTickets = $data['open_tickets'] ?? [];
$myTickets = $data['my_tickets'] ?? [];
$problems = $data['problems'] ?? [];
$ticketTemplates = is_array($data['ticket_templates'] ?? null) ? $data['ticket_templates'] : [];
$email = (string)($data['email'] ?? '');
$mode = (string)($data['mode'] ?? 'whatsapp_demo');
$error = (string)($data['error'] ?? '');
$notice = (string)($data['notice'] ?? '');
if (!empty($_GET['photo_failed'])) {
    $error = t('qr_msg_photo_failed');
}
$placeType = $room ? (string)($room->place_type ?? 'classroom') : 'classroom';
$isPlace = $placeType !== 'classroom';
$lang = function_exists('currentLang') ? currentLang() : 'ar';
$dir = $lang === 'en' ? 'ltr' : 'rtl';
$statusLabel = static function (string $status): string {
    $key = 'qr_status_' . mb_strtolower(str_replace(' ', '_', trim($status)));
    $label = t($key);
    return $label === $key ? $status : $label;
};
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang, ENT_QUOTES, 'UTF-8') ?>" dir="<?= $dir ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars(t($isPlace ? 'qr_title_place' : 'qr_title'), ENT_QUOTES, 'UTF-8') ?></title>
<style>
  *{box-sizing:border-box} body{margin:0;font-family:Tahoma,Arial,sans-serif;background:#f3f5fb;color:#17203a}
  .wrap{max-width:560px;margin:0 auto;padding:18px 14px 40px}
  .card{background:#fff;border:1px solid #e3e7f2;border-radius:18px;padding:20px;margin-bottom:14px;box-shadow:0 6px 22px rgba(20,30,70,.06)}
  h1{font-size:24px;margin:0 0 6px} h2{font-size:18px;margin:0 0 12px}
  .muted{color:#66708c;font-size:14px;line-height:1.7}
  .room{font-size:15px;line-height:1.9}
  .badge{display:inline-block;padding:3px 12px;border-radius:999px;font-size:13px;font-weight:bold}
  .ok{background:#e5f6ec;color:#157347}.warn{background:#fff4d6;color:#8a6100}.bad{background:#fde8e8;color:#b42318}
  label{display:block;font-weight:bold;font-size:14px;margin:14px 0 6px}
  input[type=email],input[type=text],input[type=tel],textarea{width:100%;padding:13px;border:1px solid #ccd3e6;border-radius:12px;font-size:16px;font-family:inherit}
  input[name=code]{text-align:center;font-size:28px;letter-spacing:8px;font-weight:bold}
  .btn{display:block;width:100%;padding:14px;border:0;border-radius:12px;background:#4f46e5;color:#fff;font-size:17px;font-weight:bold;cursor:pointer;margin-top:16px;font-family:inherit}
  .btn:active{opacity:.85}
  .alert{border-radius:12px;padding:12px 14px;margin-bottom:14px;font-size:14px;line-height:1.7}
  .alert-error{background:#fde8e8;color:#7a1d15}.alert-ok{background:#e5f6ec;color:#0f5132}.alert-warn{background:#fff4d6;color:#664d03}
  .problems{display:grid;grid-template-columns:1fr 1fr;gap:9px}
  .problems label{margin:0;font-weight:normal}
  .problems input{display:none}
  .problems span{display:block;text-align:center;padding:13px 6px;border:1.5px solid #ccd3e6;border-radius:12px;font-size:15px;cursor:pointer;background:#fff}
  .problems input:checked+span{border-color:#4f46e5;background:#eef0ff;font-weight:bold;color:#3730a3}
  .ticket{border-top:1px solid #edf0f8;padding:11px 0}
  .ticket:first-of-type{border-top:0}
  .small{font-size:13px;color:#66708c}
  .logout{background:none;border:0;color:#66708c;text-decoration:underline;cursor:pointer;font-family:inherit;font-size:14px;padding:0}
  .updates{margin-top:8px;background:#f6f8ff;border:1px solid #e3e7f2;border-radius:12px;padding:10px 12px}
  .updates h3{margin:0 0 6px;font-size:13px;color:#4f46e5}
  .update{font-size:14px;line-height:1.7;padding:4px 0;border-top:1px dashed #e3e7f2;overflow-wrap:anywhere}
  .update:first-of-type{border-top:0}
  .rating-box{margin-top:10px;background:#fffbeb;border:1px solid #fde68a;border-radius:12px;padding:12px}
  .rating-stars{display:flex;gap:6px;direction:ltr;justify-content:flex-end}
  .rating-stars label{margin:0}
  .rating-stars input{position:absolute;opacity:0;pointer-events:none}
  .rating-stars span{display:grid;place-items:center;width:44px;height:44px;border:1.5px solid #d6d3d1;border-radius:12px;background:#fff;color:#a8a29e;font-size:22px;cursor:pointer}
  .rating-stars label:has(input:checked) span,.rating-stars label:has(~ label input:checked) span{background:#fef9c3;border-color:#eab308;color:#ca8a04}
  .rating-stars input:focus-visible+span{outline:3px solid #818cf8;outline-offset:2px}
  .rating-result{margin-top:8px;color:#92400e;font-weight:bold}
  @media (prefers-color-scheme:dark){
    body{background:#0b1220;color:#f2f4f7}.card{background:#111827;border-color:#334155;box-shadow:none}
    .muted,.small{color:#cbd5e1}input[type=email],input[type=text],input[type=tel],textarea{background:#0f172a;color:#f8fafc;border-color:#475569}
    .problems span{background:#0f172a;border-color:#475569;color:#f2f4f7}.problems input:checked+span{background:#312e81;color:#e0e7ff}
    .ticket{border-color:#334155}.updates{background:#0f172a;border-color:#334155}.update{border-color:#334155}
    .rating-box{background:#292006;border-color:#854d0e}.rating-stars span{background:#111827;border-color:#57534e}
    .rating-result{color:#fde68a}.logout{color:#cbd5e1}
  }
</style>
</head>
<body>
<div class="wrap">
  <?php if ($step === 'not_found' || !$room): ?>
    <div class="card">
      <h1><?= htmlspecialchars(t('qr_title'), ENT_QUOTES, 'UTF-8') ?></h1>
      <p class="muted"><?= htmlspecialchars(t('qr_msg_room_not_found'), ENT_QUOTES, 'UTF-8') ?></p>
    </div>
  <?php else: ?>
    <div class="card">
      <h1><?= htmlspecialchars((string)$room->name, ENT_QUOTES, 'UTF-8') ?></h1>
      <div class="room muted">
        <?php if (trim((string)$room->building) !== ''): ?><?= htmlspecialchars((string)$room->building, ENT_QUOTES, 'UTF-8') ?> · <?php endif; ?>
        <?= htmlspecialchars((string)$room->campus, ENT_QUOTES, 'UTF-8') ?>
      </div>
      <?php if (!$isPlace): ?>
      <p style="margin:12px 0 0">
        <span class="badge <?= (int)$room->readiness >= 90 ? 'ok' : ((int)$room->readiness >= 60 ? 'warn' : 'bad') ?>">
          <?= htmlspecialchars(t('qr_readiness', ['pct' => (int)$room->readiness]), ENT_QUOTES, 'UTF-8') ?>
        </span>
      </p>
      <?php else: ?>
      <p style="margin:12px 0 0"><span class="badge ok"><?= htmlspecialchars(t('places_type_' . $placeType), ENT_QUOTES, 'UTF-8') ?></span></p>
      <?php endif; ?>
    </div>

    <?php if ($notice !== ''): ?><div class="alert alert-ok"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert alert-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>

    <?php if (!empty($openTickets)): ?>
      <div class="alert alert-warn">
        <strong><?= htmlspecialchars(t($isPlace ? 'qr_open_tickets_title_place' : 'qr_open_tickets_title'), ENT_QUOTES, 'UTF-8') ?></strong>
        <?php foreach ($openTickets as $ot): ?>
          <div>• <?= htmlspecialchars(renamedTicketSubject((string)$ot->subject), ENT_QUOTES, 'UTF-8') ?>
            <span class="small">(<?= htmlspecialchars($statusLabel((string)$ot->status), ENT_QUOTES, 'UTF-8') ?>)</span>
          </div>
        <?php endforeach; ?>
        <div class="small"><?= htmlspecialchars(t('qr_open_tickets_hint'), ENT_QUOTES, 'UTF-8') ?></div>
      </div>
    <?php endif; ?>

    <?php if ($step === 'email' && $mode === 'whatsapp_official'): ?>
      <div class="card">
        <h2><?= htmlspecialchars(t('qr_email_title'), ENT_QUOTES, 'UTF-8') ?></h2>
        <p class="muted"><?= htmlspecialchars(t('qr_msg_whatsapp_official'), ENT_QUOTES, 'UTF-8') ?></p>
      </div>
    <?php elseif ($step === 'email' && $mode === 'whatsapp_demo'): ?>
      <div class="card">
        <h2><?= htmlspecialchars(t('qr_email_title'), ENT_QUOTES, 'UTF-8') ?></h2>
        <p class="muted"><?= htmlspecialchars(t($isPlace ? 'qr_whatsapp_hint_place' : 'qr_whatsapp_hint'), ENT_QUOTES, 'UTF-8') ?></p>
        <form method="POST" action="<?= url('qr/send_code') ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="classroom_id" value="<?= (int)$room->id ?>"><input type="hidden" name="place_id" value="<?= (int)$room->id ?>">
          <label for="whatsapp"><?= htmlspecialchars(t('qr_whatsapp_label'), ENT_QUOTES, 'UTF-8') ?></label>
          <input type="tel" id="whatsapp" name="whatsapp" required dir="ltr" autocomplete="tel" inputmode="tel"
                 placeholder="05xxxxxxxx" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>">
          <label for="name"><?= htmlspecialchars(t('qr_name_label'), ENT_QUOTES, 'UTF-8') ?></label>
          <input type="text" id="name" name="name" autocomplete="name" maxlength="120"
                 placeholder="<?= htmlspecialchars(t('qr_name_placeholder'), ENT_QUOTES, 'UTF-8') ?>">
          <button class="btn" type="submit"><?= htmlspecialchars(t('qr_whatsapp_enter'), ENT_QUOTES, 'UTF-8') ?></button>
        </form>
      </div>
    <?php elseif ($step === 'email'): ?>
      <div class="card">
        <h2><?= htmlspecialchars(t('qr_email_title'), ENT_QUOTES, 'UTF-8') ?></h2>
        <p class="muted"><?= htmlspecialchars(t('qr_email_hint'), ENT_QUOTES, 'UTF-8') ?></p>
        <form method="POST" action="<?= url('qr/send_code') ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="classroom_id" value="<?= (int)$room->id ?>"><input type="hidden" name="place_id" value="<?= (int)$room->id ?>">
          <label for="email"><?= htmlspecialchars(t('qr_email_label'), ENT_QUOTES, 'UTF-8') ?></label>
          <input type="email" id="email" name="email" required dir="ltr" autocomplete="email"
                 placeholder="name@example.com" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>">
          <button class="btn" type="submit"><?= htmlspecialchars(t('qr_send_code'), ENT_QUOTES, 'UTF-8') ?></button>
        </form>
      </div>
    <?php elseif ($step === 'code'): ?>
      <div class="card">
        <h2><?= htmlspecialchars(t('qr_code_title'), ENT_QUOTES, 'UTF-8') ?></h2>
        <p class="muted"><?= htmlspecialchars(t('qr_code_hint', ['email' => $email]), ENT_QUOTES, 'UTF-8') ?></p>
        <form method="POST" action="<?= url('qr/verify') ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="classroom_id" value="<?= (int)$room->id ?>"><input type="hidden" name="place_id" value="<?= (int)$room->id ?>">
          <label for="code"><?= htmlspecialchars(t('qr_code_label'), ENT_QUOTES, 'UTF-8') ?></label>
          <input type="text" id="code" name="code" required dir="ltr" inputmode="numeric"
                 autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" placeholder="------">
          <button class="btn" type="submit"><?= htmlspecialchars(t('qr_verify'), ENT_QUOTES, 'UTF-8') ?></button>
        </form>
        <form method="POST" action="<?= url('qr/send_code') ?>" style="margin-top:14px">
          <?= csrf_field() ?>
          <input type="hidden" name="classroom_id" value="<?= (int)$room->id ?>"><input type="hidden" name="place_id" value="<?= (int)$room->id ?>">
          <input type="hidden" name="email" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>">
          <button class="logout" type="submit"><?= htmlspecialchars(t('qr_resend_code'), ENT_QUOTES, 'UTF-8') ?></button>
        </form>
      </div>
    <?php elseif ($step === 'tickets'): ?>
      <div class="card">
        <h2><?= htmlspecialchars(t('qr_report_title'), ENT_QUOTES, 'UTF-8') ?></h2>
        <p class="muted"><?= htmlspecialchars(t($isPlace ? 'qr_report_hint_place' : 'qr_report_hint'), ENT_QUOTES, 'UTF-8') ?></p>
        <form method="POST" action="<?= url('qr/create') ?>" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <input type="hidden" name="classroom_id" value="<?= (int)$room->id ?>"><input type="hidden" name="place_id" value="<?= (int)$room->id ?>">
          <?php if ($ticketTemplates !== []): ?>
          <label><?= htmlspecialchars(t('ticket_templates_title'), ENT_QUOTES, 'UTF-8') ?></label>
          <p class="muted" style="margin:0 0 9px"><?= htmlspecialchars(t('ticket_templates_hint'), ENT_QUOTES, 'UTF-8') ?></p>
          <input type="hidden" name="problem" id="qrProblem" value="other">
          <div class="problems">
            <?php foreach ($ticketTemplates as $template): ?>
              <label>
                <input type="radio" name="template_id" value="<?= (int)$template->id ?>"
                       data-template-subject="<?= htmlspecialchars(renamedTicketSubject((string)$template->subject), ENT_QUOTES, 'UTF-8') ?>"
                       data-template-description="<?= htmlspecialchars((string)$template->description, ENT_QUOTES, 'UTF-8') ?>"
                       data-problem="other">
                <span><?= htmlspecialchars((string)$template->name, ENT_QUOTES, 'UTF-8') ?></span>
              </label>
            <?php endforeach; ?>
            <?php foreach (['cleaning', 'other'] as $extraProblem): ?>
              <label>
                <input type="radio" name="template_id" value="0"
                       data-template-subject="" data-template-description=""
                       data-problem="<?= $extraProblem ?>" <?= $extraProblem === 'other' ? 'checked' : '' ?>>
                <span><?= htmlspecialchars(t('qr_problem_' . $extraProblem), ENT_QUOTES, 'UTF-8') ?></span>
              </label>
            <?php endforeach; ?>
          </div>
          <label for="subject"><?= htmlspecialchars(t('tickets_subject_label'), ENT_QUOTES, 'UTF-8') ?></label>
          <input type="text" id="subject" name="subject" maxlength="190" value="">
          <?php else: ?>
          <label><?= htmlspecialchars(t('qr_problem_label'), ENT_QUOTES, 'UTF-8') ?></label>
          <div class="problems">
            <?php $firstProblem = true; foreach ($problems as $key => $labelKey): ?>
              <label>
                <input type="radio" name="problem" value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>" <?= $firstProblem ? 'checked' : '' ?>><?php $firstProblem = false; ?>
                <span><?= htmlspecialchars(t($labelKey), ENT_QUOTES, 'UTF-8') ?></span>
              </label>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
          <label for="description"><?= htmlspecialchars(t('qr_description_label'), ENT_QUOTES, 'UTF-8') ?></label>
          <textarea id="description" name="description" rows="3" maxlength="2000"
                    placeholder="<?= htmlspecialchars(t('qr_description_placeholder'), ENT_QUOTES, 'UTF-8') ?>"></textarea>
          <label for="photo"><?= htmlspecialchars(t('qr_photo_label'), ENT_QUOTES, 'UTF-8') ?></label>
          <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">
          <?php if ($mode !== 'whatsapp_demo'): ?>
          <label for="phone"><?= htmlspecialchars(t('qr_phone_label'), ENT_QUOTES, 'UTF-8') ?></label>
          <input type="tel" id="phone" name="phone" dir="ltr" autocomplete="tel" maxlength="20" placeholder="05xxxxxxxx">
          <?php endif; ?>
          <button class="btn" type="submit"><?= htmlspecialchars(t('qr_submit'), ENT_QUOTES, 'UTF-8') ?></button>
        </form>
      </div>

      <div class="card">
        <h2><?= htmlspecialchars(t('qr_my_tickets'), ENT_QUOTES, 'UTF-8') ?></h2>
        <?php if (empty($myTickets)): ?>
          <p class="muted"><?= htmlspecialchars(t('qr_my_tickets_empty'), ENT_QUOTES, 'UTF-8') ?></p>
        <?php else: ?>
          <?php foreach ($myTickets as $mt): ?>
            <div class="ticket">
              <div><strong><?= htmlspecialchars(renamedTicketSubject((string)$mt->subject), ENT_QUOTES, 'UTF-8') ?></strong></div>
              <div class="small">
                <?= htmlspecialchars(trim((string)($mt->campus ?? '') . ' - ' . (string)($mt->building ?? '') . ' - ' . (string)($mt->classroom_name ?? ''), ' -'), ENT_QUOTES, 'UTF-8') ?>
                · <?= htmlspecialchars($statusLabel((string)$mt->status), ENT_QUOTES, 'UTF-8') ?>
                · <?= htmlspecialchars(substr((string)$mt->created_at, 0, 10), ENT_QUOTES, 'UTF-8') ?>
              </div>

              <?php if (!empty($mt->can_rate)): ?>
                <form class="rating-box" method="POST" action="<?= url('qr/rate') ?>">
                  <?= csrf_field() ?>
                  <input type="hidden" name="classroom_id" value="<?= (int)$room->id ?>">
                  <input type="hidden" name="place_id" value="<?= (int)$room->id ?>">
                  <input type="hidden" name="ticket_id" value="<?= (int)$mt->id ?>">
                  <strong><?= htmlspecialchars(t('surveys_ticket_title'), ENT_QUOTES, 'UTF-8') ?></strong>
                  <p class="small"><?= htmlspecialchars(t('surveys_ticket_prompt'), ENT_QUOTES, 'UTF-8') ?></p>
                  <div class="rating-stars" role="radiogroup" aria-label="<?= htmlspecialchars(t('surveys_rate_question'), ENT_QUOTES, 'UTF-8') ?>">
                    <?php for ($star = 1; $star <= 5; $star++): ?>
                      <label>
                        <input type="radio" name="rating" value="<?= $star ?>" required>
                        <span aria-hidden="true">★</span>
                        <span class="small" style="position:absolute;opacity:0"><?= htmlspecialchars(t('surveys_stars', ['count' => $star]), ENT_QUOTES, 'UTF-8') ?></span>
                      </label>
                    <?php endfor; ?>
                  </div>
                  <label for="qrRatingComment<?= (int)$mt->id ?>"><?= htmlspecialchars(t('surveys_rate_notes_label'), ENT_QUOTES, 'UTF-8') ?></label>
                  <textarea id="qrRatingComment<?= (int)$mt->id ?>" name="comment" rows="2" maxlength="2000"
                            placeholder="<?= htmlspecialchars(t('surveys_rate_notes_placeholder'), ENT_QUOTES, 'UTF-8') ?>"></textarea>
                  <button class="btn" type="submit"><?= htmlspecialchars(t('surveys_rate_submit'), ENT_QUOTES, 'UTF-8') ?></button>
                </form>
              <?php elseif (!empty($mt->rating) && $mt->rating->rating !== null): ?>
                <div class="rating-result">
                  <?= htmlspecialchars(t('surveys_ticket_result', ['rating' => (int)$mt->rating->rating]), ENT_QUOTES, 'UTF-8') ?>
                </div>
              <?php endif; ?>
              <?php if (!empty($mt->visible_updates)): ?>
                <div class="updates">
                  <h3><?= htmlspecialchars(t('qr_ticket_updates'), ENT_QUOTES, 'UTF-8') ?></h3>
                  <?php foreach ($mt->visible_updates as $vu): ?>
                    <div class="update">
                      <?php if (trim((string)($vu->user_name ?? '')) !== ''): ?>
                        <strong><?= htmlspecialchars((string)$vu->user_name, ENT_QUOTES, 'UTF-8') ?>:</strong>
                      <?php endif; ?>
                      <?= htmlspecialchars((string)$vu->comment, ENT_QUOTES, 'UTF-8') ?>
                      <span class="small">· <?= htmlspecialchars(substr((string)$vu->created_at, 0, 16), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
        <form method="POST" action="<?= url('qr/logout') ?>" style="margin-top:16px">
          <?= csrf_field() ?>
          <button class="logout" type="submit"><?= htmlspecialchars(t('qr_logout'), ENT_QUOTES, 'UTF-8') ?></button>
        </form>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>
<script>
(function(){
  var subject=document.getElementById('subject');
  var description=document.getElementById('description');
  document.querySelectorAll('input[name="template_id"]').forEach(function(radio){
    radio.addEventListener('change',function(){
      if(!radio.checked) return;
      if(subject) subject.value=radio.dataset.templateSubject||'';
      if(description) description.value=radio.dataset.templateDescription||'';
      var problem=document.getElementById('qrProblem');
      if(problem) problem.value=radio.dataset.problem||'other';
    });
  });
})();
</script>
</body>
</html>
