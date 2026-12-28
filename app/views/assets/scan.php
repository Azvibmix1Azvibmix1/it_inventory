<?php require APPROOT . '/views/layouts/header.php'; ?>
<?php
$users = is_array($data['users'] ?? null) ? $data['users'] : [];
$canAssign = !empty($data['can_assign']);
$canEdit = !empty($data['can_edit']);
$canTicket = !empty($data['can_ticket']);
$canLocations = !empty($data['can_locations']);
?>
<div class="page-wrap device-scan-page">
  <div class="page-head">
    <div>
      <h1 class="page-title"><i class="bi bi-upc-scan text-primary ms-2"></i><?= t('device_scan_title') ?></h1>
      <div class="page-sub"><?= t('device_scan_sub') ?></div>
    </div>
    <a class="btn btn-light border btn-soft" href="<?= url('assets/index') ?>"><i class="bi bi-arrow-right ms-1"></i><?= t('assets_back_to_list') ?></a>
  </div>
  <?php if (function_exists('flash')) flash('asset_msg'); ?>
  <div class="row g-3">
    <div class="col-lg-6">
      <div class="cardx h-100">
        <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
          <span><i class="bi bi-camera text-primary ms-1"></i><?= t('device_scan_title') ?></span>
          <span class="d-flex gap-2">
            <button type="button" id="scanTorchBtn" class="btn btn-sm btn-light border" hidden><i class="bi bi-lightbulb ms-1"></i><?= t('device_scan_torch') ?></button>
            <button type="button" id="scanToggleBtn" class="btn btn-sm btn-primary"><i class="bi bi-play-fill ms-1"></i><?= t('device_scan_start') ?></button>
          </span>
        </div>
        <div class="cardx-body">
          <div class="device-scan-frame">
            <video id="scanVideo" playsinline muted hidden></video>
            <div id="scanPlaceholder" class="device-scan-placeholder"><i class="bi bi-upc-scan"></i><span><?= t('device_scan_camera_hint') ?></span></div>
            <div class="device-scan-line" id="scanLine" hidden></div>
          </div>
          <div id="scanFeedback" class="alert alert-light border mt-3 mb-0" role="status"><?= t('device_scan_waiting') ?></div>
        </div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="cardx mb-3">
        <div class="card-header"><i class="bi bi-keyboard text-primary ms-1"></i><?= t('device_scan_manual') ?></div>
        <div class="cardx-body">
          <form id="scanManualForm" class="d-flex gap-2">
            <input id="scanManualInput" class="form-control" dir="ltr" autocomplete="off" inputmode="text" placeholder="<?= t('device_scan_manual_ph') ?>">
            <button class="btn btn-primary px-4" type="submit"><?= t('device_scan_search') ?></button>
          </form>
          <p class="small text-muted mt-3 mb-0"><?= t('device_scan_labels_note') ?></p>
        </div>
      </div>
      <div id="scanResult" hidden></div>
    </div>
  </div>
</div>
<script src="<?= htmlspecialchars(function_exists('assetUrl') ? assetUrl('js/zxing-browser.min.js?V=1') : 'js/zxing-browser.min.js?V=1', ENT_QUOTES, 'UTF-8') ?>"></script>
<script>
(function(){
  const video=document.getElementById('scanVideo'), placeholder=document.getElementById('scanPlaceholder'),
    line=document.getElementById('scanLine'), toggle=document.getElementById('scanToggleBtn'),
    torchBtn=document.getElementById('scanTorchBtn'), feedback=document.getElementById('scanFeedback'),
    result=document.getElementById('scanResult'), manual=document.getElementById('scanManualForm'),
    input=document.getElementById('scanManualInput');
  const labels={
    start:<?= json_encode(t('device_scan_start')) ?>, stop:<?= json_encode(t('device_scan_stop')) ?>,
    searching:<?= json_encode(t('device_scan_searching')) ?>, found:<?= json_encode(t('device_scan_found')) ?>,
    unsupported:<?= json_encode(t('device_scan_unsupported')) ?>, denied:<?= json_encode(t('device_scan_denied')) ?>, invalid:<?= json_encode(t('device_scan_invalid')) ?>,
    again:<?= json_encode(t('device_scan_again')) ?>, card:<?= json_encode(t('device_scan_open_card')) ?>,
    ticket:<?= json_encode(t('device_scan_open_ticket')) ?>, label:<?= json_encode(t('device_scan_print_label')) ?>,
    location:<?= json_encode(t('device_scan_location')) ?>, history:<?= json_encode(t('device_scan_history')) ?>,
    noHistory:<?= json_encode(t('device_scan_no_history')) ?>, transferTo:<?= json_encode(t('device_scan_transfer_to')) ?>,
    transfer:<?= json_encode(t('device_scan_transfer_btn')) ?>, choose:<?= json_encode(t('device_scan_choose_employee')) ?>,
    custody:<?= json_encode(t('device_scan_current_custody')) ?>, unassigned:<?= json_encode(t('device_scan_unassigned')) ?>,
    tag:<?= json_encode(t('assets_field_tag')) ?>, serial:<?= json_encode(t('assets_field_serial')) ?>,
    status:<?= json_encode(t('assets_status_label')) ?>, loc:<?= json_encode(t('assets_field_location')) ?>
  };
  const users=<?= json_encode(array_map(static fn($u)=>['id'=>(int)($u->id??0),'name'=>(string)($u->name??$u->username??'')], $users), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
  const canAssign=<?= $canAssign ? 'true' : 'false' ?>, canTicket=<?= $canTicket ? 'true' : 'false' ?>,
    canLocations=<?= $canLocations ? 'true' : 'false' ?>;
  const csrf=<?= json_encode(function_exists('csrf_token') ? csrf_token() : '') ?>;
  let stream=null, detector=null, raf=0, busy=false, lastCode='', lastAt=0, torchOn=false, starting=false, zxingControls=null;
  const esc=s=>String(s??'').replace(/[&<>"']/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m]));
  function setFeedback(text, cls){ feedback.className='alert mt-3 mb-0 '+(cls||'alert-light border'); feedback.textContent=text; }
  function stopCamera(){
    cancelAnimationFrame(raf); raf=0;
    if(zxingControls){ try{ zxingControls.stop(); }catch(e){} zxingControls=null; }
    if(stream){ stream.getTracks().forEach(t=>t.stop()); stream=null; }
    video.hidden=true; line.hidden=true; placeholder.hidden=false; torchBtn.hidden=true; torchOn=false;
    toggle.innerHTML='<i class="bi bi-play-fill ms-1"></i>'+esc(labels.start);
  }
  async function detectLoop(){
    if(!stream || !detector) return;
    try{
      const codes=await detector.detect(video);
      if(codes && codes.length && codes[0].rawValue){ onScanned(codes[0].rawValue); if(!stream) return; }
    }catch(e){}
    raf=requestAnimationFrame(detectLoop);
  }
  async function startCamera(){
    if(starting || stream) return;
    starting=true;
    try{ await startCameraInner(); }finally{ starting=false; }
  }
  function onScanned(raw){
    const code=String(raw||'').trim(), now=Date.now();
    if(code && (code!==lastCode || now-lastAt>3000)){ lastCode=code; lastAt=now; stopCamera(); lookup(code); }
  }
  async function startCameraInner(){
    if(!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia){
      setFeedback(labels.unsupported,'alert-warning'); input.focus(); return;
    }
    let hasNative=('BarcodeDetector' in window);
    const hasFallback=!!(window.ZXingBrowser && ZXingBrowser.BrowserMultiFormatReader);
    if(!hasNative && !hasFallback){
      setFeedback(labels.unsupported,'alert-warning'); input.focus(); return;
    }
    try{
      if(hasNative){
        try{
          let formats=['qr_code','code_128','code_39','ean_13','ean_8','upc_a','upc_e','itf','codabar','data_matrix','pdf417'];
          if(BarcodeDetector.getSupportedFormats){
            const supported=await BarcodeDetector.getSupportedFormats();
            formats=formats.filter(f=>supported.includes(f));
          }
          detector=new BarcodeDetector(formats.length?{formats}:undefined);
        }catch(e){
          // كاشف أصلي معطوب: جرّب ZXing بدل إعلان رفض الكاميرا
          detector=null; hasNative=false;
          if(!hasFallback) throw e;
        }
      }
      stream=await navigator.mediaDevices.getUserMedia({video:{facingMode:{ideal:'environment'}},audio:false});
      video.srcObject=stream; await video.play();
      video.hidden=false; placeholder.hidden=true; line.hidden=false;
      toggle.innerHTML='<i class="bi bi-stop-fill ms-1"></i>'+esc(labels.stop);
      const track=stream.getVideoTracks()[0];
      const caps=track && track.getCapabilities ? track.getCapabilities() : {};
      torchBtn.hidden=!caps.torch;
      if(hasNative){
        detectLoop();
      }else{
        // Safari/iOS has no BarcodeDetector: decode locally with ZXing.
        // Frames stay on the device; nothing is sent anywhere.
        const reader=new ZXingBrowser.BrowserMultiFormatReader();
        zxingControls=await reader.decodeFromStream(stream, video, (result)=>{
          if(result) onScanned(result.getText ? result.getText() : result.text);
        });
        if(!stream){ try{ zxingControls.stop(); }catch(e){} zxingControls=null; }
      }
    }catch(e){ stopCamera(); setFeedback(labels.denied,'alert-danger'); input.focus(); }
  }
  toggle.addEventListener('click',()=>stream?stopCamera():startCamera());
  torchBtn.addEventListener('click',async()=>{
    const track=stream && stream.getVideoTracks()[0]; if(!track) return;
    torchOn=!torchOn;
    try{ await track.applyConstraints({advanced:[{torch:torchOn}]}); }catch(e){ torchOn=false; }
  });
  window.addEventListener('pagehide',stopCamera);
  function renderAsset(a){
    const logs=(a.logs||[]).map(l=>'<li class="list-group-item"><div>'+esc(l.details||l.action)+'</div><small class="text-muted" dir="ltr">'+esc(l.at)+'</small>'+(l.user?' <small class="text-muted">'+esc(l.user)+'</small>':'')+'</li>').join('');
    const options=users.filter(u=>u.id!==a.assigned_id).map(u=>'<option value="'+u.id+'">'+esc(u.name)+'</option>').join('');
    result.innerHTML='<div class="cardx"><div class="card-header d-flex justify-content-between gap-2 flex-wrap"><span><i class="bi bi-pc-display text-primary ms-1"></i>'+esc(a.name||a.tag)+'</span><span class="badge bg-success">'+esc(labels.found)+'</span></div>'
      +'<div class="cardx-body"><div class="row g-2">'
      +'<div class="col-6"><div class="stat-tile"><small class="text-muted">'+esc(labels.tag)+'</small><div class="fw-bold" dir="ltr">'+esc(a.tag||'—')+'</div></div></div>'
      +'<div class="col-6"><div class="stat-tile"><small class="text-muted">'+esc(labels.serial)+'</small><div class="fw-bold" dir="ltr">'+esc(a.serial||'—')+'</div></div></div>'
      +'<div class="col-6"><div class="stat-tile"><small class="text-muted">'+esc(labels.status)+'</small><div class="fw-bold">'+esc(a.status||'—')+'</div></div></div>'
      +'<div class="col-6"><div class="stat-tile"><small class="text-muted">'+esc(labels.custody)+'</small><div class="fw-bold">'+esc(a.assigned||labels.unassigned)+'</div></div></div>'
      +'<div class="col-12"><div class="stat-tile"><small class="text-muted">'+esc(labels.loc)+'</small><div class="fw-bold">'+esc(a.location||'—')+'</div></div></div></div>'
      +'<div class="d-grid gap-2 mt-3"><a class="btn btn-primary" href="'+esc(a.show_url)+'">'+esc(labels.card)+'</a>'
      +(canTicket?'<a class="btn btn-outline-primary" href="'+esc(a.ticket_url)+'">'+esc(labels.ticket)+'</a>':'')
      +'<a class="btn btn-light border" target="_blank" rel="noopener" href="'+esc(a.label_url)+'">'+esc(labels.label)+'</a>'
      +(canLocations&&a.location_id?'<a class="btn btn-light border" href="'+esc(a.location_url)+'">'+esc(labels.location)+'</a>':'')
      +'<button type="button" class="btn btn-light border" id="scanAgainBtn">'+esc(labels.again)+'</button></div>'
      +(canAssign?'<form method="post" action="<?= url('assets/assign') ?>" class="mt-3"><input type="hidden" name="csrf_token" value="'+esc(csrf)+'"><input type="hidden" name="asset_id" value="'+a.id+'"><label class="form-label fw-bold">'+esc(labels.transferTo)+'</label><div class="d-flex gap-2"><select class="form-select" name="user_id" required><option value="">'+esc(labels.choose)+'</option>'+options+'</select><button class="btn btn-warning text-nowrap" type="submit">'+esc(labels.transfer)+'</button></div></form>':'')
      +'<h6 class="fw-bold mt-4">'+esc(labels.history)+'</h6>'+(logs?'<ul class="list-group">'+logs+'</ul>':'<p class="text-muted mb-0">'+esc(labels.noHistory)+'</p>')
      +'</div></div>';
    result.hidden=false;
    document.getElementById('scanAgainBtn').addEventListener('click',()=>{ result.hidden=true; result.innerHTML=''; input.value=''; startCamera(); });
    result.scrollIntoView({behavior:'smooth',block:'start'});
  }
  async function lookup(code){
    code=String(code||'').trim(); if(!code||busy) return;
    busy=true; setFeedback(labels.searching,'alert-info');
    try{
      const body=new URLSearchParams({code,csrf_token:csrf});
      const res=await fetch(<?= json_encode(url('assets/scan_lookup')) ?>,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded','Accept':'application/json','X-Requested-With':'XMLHttpRequest'},body});
      const data=await res.json();
      if(data.ok && data.asset){
        setFeedback(labels.found,'alert-success');
        if(navigator.vibrate) navigator.vibrate(120);
        renderAsset(data.asset);
      }else{
        setFeedback(data.message||labels.unsupported,'alert-warning'); result.hidden=true;
      }
    }catch(e){ setFeedback(labels.invalid,'alert-danger'); }
    busy=false;
  }
  manual.addEventListener('submit',e=>{ e.preventDefault(); stopCamera(); lookup(input.value); });
})();
</script>
<?php require APPROOT . '/views/layouts/footer.php'; ?>
