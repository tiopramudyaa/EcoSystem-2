<!DOCTYPE html>
<html lang="<?php echo $lang;?>">
<head>
<meta charset="UTF-8">
<link rel="icon" href="/lapor-assets/favicon.ico">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo $T['page_title'];?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400;1,600&family=Outfit:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --maroon:     #C41E28;
  --maroon-dk:  #9B1520;
  --maroon-lt:  #FDECED;
  --maroon-md:  #E03040;
  --maroon-glow:rgba(196,30,40,.14);
  --white:      #FFFFFF;
  --grey-50:    #F8F8F8;
  --grey-100:   #F0F0F0;
  --grey-200:   #E4E4E4;
  --grey-300:   #CACACA;
  --grey-400:   #A0A0A0;
  --grey-500:   #737373;
  --grey-600:   #525252;
  --grey-700:   #404040;
  --grey-800:   #262626;
  --grey-900:   #171717;
  --shadow-xs:  0 1px 3px rgba(0,0,0,.06);
  --shadow-sm:  0 2px 8px rgba(0,0,0,.08),0 1px 2px rgba(0,0,0,.04);
  --shadow-md:  0 4px 16px rgba(0,0,0,.1),0 2px 4px rgba(0,0,0,.05);
  --shadow-lg:  0 8px 32px rgba(0,0,0,.12),0 4px 8px rgba(0,0,0,.06);
  --shadow-xl:  0 20px 60px rgba(0,0,0,.14),0 8px 20px rgba(0,0,0,.08);
  --radius:     12px;
  --trans:      all .2s ease;
}
html{scroll-behavior:smooth}
body{font-family:'Outfit',sans-serif;background:var(--grey-50);color:var(--grey-800);min-height:100vh;font-size:14px;line-height:1.6;}

/* TOP BAR */
.topbar{background:var(--maroon-dk);padding:0 40px;height:40px;display:flex;align-items:center;justify-content:space-between;}
.topbar-l{font-size:10.5px;color:rgba(255,255,255,.45);letter-spacing:.07em;font-weight:500;}
.topbar-links{display:flex;gap:6px;align-items:center;}
.tlink{display:inline-flex;align-items:center;gap:5px;height:24px;padding:0 10px;border-radius:20px;font-size:10.5px;font-weight:500;text-decoration:none;border:1px solid rgba(255,255,255,.12);color:rgba(255,255,255,.45);transition:var(--trans);}
.tlink:hover{color:rgba(255,255,255,.9);border-color:rgba(255,255,255,.3);background:rgba(255,255,255,.08);}
.tlink.wa{color:rgba(134,239,172,.7);border-color:rgba(134,239,172,.2);}
.tlink.wa:hover{color:#86EFAC;}
.tlink.em{color:rgba(147,197,253,.7);border-color:rgba(147,197,253,.2);}
.tlink.em:hover{color:#93C5FD;}

/* Language switcher in topbar */
.lang-switch{display:inline-flex;align-items:center;gap:5px;height:24px;padding:0 10px;border-radius:20px;font-size:10.5px;font-weight:600;text-decoration:none;cursor:pointer;transition:var(--trans);border:1px solid rgba(255,255,255,.25);color:rgba(255,255,255,.75);background:rgba(255,255,255,.07);letter-spacing:.04em;}
.lang-switch:hover{background:rgba(255,255,255,.14);border-color:rgba(255,255,255,.4);color:#fff;}
.lang-switch svg{opacity:.7;}
@media(max-width:640px){.topbar{padding:0 16px;}.topbar-l{display:none;}}

/* HEADER */
.header{background:#111111;border-bottom:1px solid #222;padding:0 40px;height:64px;display:flex;align-items:center;justify-content:space-between;box-shadow:var(--shadow-sm);}
.logo img{height:32px;width:auto;object-fit:contain;}
.hdr-right{display:flex;align-items:center;gap:10px;}
.live-badge{display:inline-flex;align-items:center;gap:7px;padding:6px 12px;background:rgba(196,30,40,.15);border:1px solid rgba(196,30,40,.3);border-radius:7px;font-size:11px;font-weight:500;color:#ff6b75;}
.live-dot{width:6px;height:6px;border-radius:50%;background:var(--maroon);animation:blink 2s infinite;}
@keyframes blink{0%,100%{opacity:1}50%{opacity:.3}}
@media(max-width:640px){.header{padding:0 16px;height:56px;}.live-badge span{display:none;}}

/* MAIN */
.main{max-width:1120px;margin:0 auto;width:100%;padding:48px 40px 80px;display:grid;grid-template-columns:1fr 440px;gap:52px;}
@media(max-width:900px){.main{grid-template-columns:1fr;gap:28px;padding:24px 16px 56px;}.panel-left{order:2;}.panel-right{order:1;}}

/* LEFT */
.panel-left{display:flex;flex-direction:column;gap:32px;}
.eyebrow{display:inline-flex;align-items:center;gap:8px;font-size:10px;font-weight:600;letter-spacing:.18em;text-transform:uppercase;color:var(--maroon);margin-bottom:12px;}
.eyebrow::after{content:'';width:20px;height:1.5px;background:var(--maroon);border-radius:2px;}
.hero h1{font-family:'Cormorant Garamond',serif;font-size:clamp(28px,4vw,48px);font-weight:500;line-height:1.12;color:var(--grey-900);letter-spacing:-.02em;margin-bottom:16px;}
.hero h1 em{font-style:italic;color:var(--maroon);}
.hero h1 span{display:block;}
.hero p{font-size:14.5px;color:var(--grey-500);line-height:1.75;max-width:400px;font-weight:300;}
.stats-row{display:flex;gap:0;background:var(--white);border:1px solid var(--grey-200);border-radius:var(--radius);overflow:hidden;box-shadow:var(--shadow-sm);}
.stat{flex:1;padding:18px 14px;text-align:center;border-right:1px solid var(--grey-200);}
.stat:last-child{border-right:none;}
.stat-num{font-family:'Cormorant Garamond',serif;font-size:30px;font-weight:600;color:var(--maroon);line-height:1;}
.stat-lbl{font-size:10px;color:var(--grey-400);margin-top:3px;font-weight:500;text-transform:uppercase;letter-spacing:.06em;}
.divider{display:flex;align-items:center;gap:12px;color:var(--grey-300);font-size:10px;letter-spacing:.1em;font-weight:600;text-transform:uppercase;}
.divider::before,.divider::after{content:'';flex:1;height:1px;background:var(--grey-200);}
.g-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;}
@media(max-width:480px){.g-grid{grid-template-columns:1fr;}}
.g-card{background:var(--white);border:1px solid var(--grey-200);border-radius:var(--radius);padding:16px;transition:var(--trans);}
.g-card:hover{border-color:rgba(123,45,62,.2);box-shadow:var(--shadow-sm);transform:translateY(-1px);}
.g-icon{font-size:18px;margin-bottom:7px;}
.g-title{font-size:12.5px;font-weight:600;color:var(--grey-800);margin-bottom:3px;}
.g-desc{font-size:11.5px;color:var(--grey-400);line-height:1.5;}

/* FORM */
.form-card{background:var(--white);border:1px solid var(--grey-200);border-radius:18px;box-shadow:var(--shadow-xl);overflow:hidden;position:sticky;top:20px;}
.form-hdr{background:var(--maroon);padding:22px 26px;position:relative;overflow:hidden;}
.form-hdr::before{content:'';position:absolute;top:-40px;right:-40px;width:120px;height:120px;border-radius:50%;background:rgba(255,255,255,.05);}
.form-hdr::after{content:'';position:absolute;bottom:-20px;left:16px;width:80px;height:80px;border-radius:50%;background:rgba(0,0,0,.08);}
.fh-title{font-family:'Cormorant Garamond',serif;font-size:22px;font-weight:500;color:#fff;letter-spacing:-.01em;position:relative;z-index:1;margin-bottom:3px;}
.fh-sub{font-size:11.5px;color:rgba(255,255,255,.55);position:relative;z-index:1;}
.form-body{padding:24px 26px;}
.alert{border-radius:8px;padding:12px 14px;font-size:12.5px;font-weight:500;display:flex;align-items:flex-start;gap:9px;margin-bottom:18px;line-height:1.5;animation:fadeIn .3s ease;}
.alert.success{background:#EDF7F2;border:1px solid rgba(22,101,52,.2);color:#166534;}
.alert.error{background:var(--maroon-lt);border:1px solid rgba(123,45,62,.2);color:var(--maroon-dk);}
@keyframes fadeIn{from{opacity:0;transform:translateY(-5px)}to{opacity:1;transform:translateY(0)}}
.fsec{margin-bottom:20px;}
.fsec-lbl{font-size:9px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(--grey-400);padding-bottom:9px;border-bottom:1px solid var(--grey-100);margin-bottom:14px;display:flex;align-items:center;gap:7px;}
.fsec-num{width:16px;height:16px;border-radius:50%;background:var(--maroon);color:#fff;font-size:8px;font-weight:700;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;}
.fg{margin-bottom:12px;}
.fg label{display:block;font-size:11.5px;font-weight:500;color:var(--grey-600);margin-bottom:5px;}
.fg label .opt{font-weight:400;color:var(--grey-400);font-size:10.5px;}
.fg label .req{color:var(--maroon);margin-left:2px;}
.fg input,.fg textarea{width:100%;background:var(--grey-50);border:1px solid var(--grey-200);border-radius:8px;padding:10px 13px;font-size:13px;font-family:'Outfit',sans-serif;color:var(--grey-800);outline:none;transition:var(--trans);box-sizing:border-box;}
.fg input::placeholder,.fg textarea::placeholder{color:var(--grey-300);}
.fg input:focus,.fg textarea:focus{border-color:var(--maroon);background:var(--white);box-shadow:0 0 0 3px var(--maroon-glow);}
.fg textarea{resize:vertical;min-height:100px;line-height:1.65;}
.fdrop{border:1.5px dashed var(--grey-200);border-radius:8px;padding:16px;text-align:center;cursor:pointer;transition:var(--trans);position:relative;background:var(--grey-50);}
.fdrop:hover{border-color:var(--maroon-md);background:var(--maroon-lt);}
.fdrop input[type=file]{position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%;}
.fdrop-icon{font-size:18px;margin-bottom:4px;}
.fdrop-txt{font-size:11.5px;color:var(--grey-500);}
.fdrop-txt strong{color:var(--grey-700);}
.fdrop-hint{font-size:10px;color:var(--grey-400);margin-top:2px;}
.cap-row{display:flex;align-items:center;gap:10px;}
.cap-box{flex-shrink:0;background:var(--grey-100);border:1px solid var(--grey-200);border-radius:8px;padding:9px 16px;font-family:'Cormorant Garamond',serif;font-size:24px;font-weight:600;color:var(--grey-700);letter-spacing:5px;user-select:none;min-width:88px;text-align:center;}
.cap-row input{flex:1;}
@media(max-width:400px){.cap-row{flex-direction:column;align-items:stretch;}.cap-box{text-align:center;}}
.btn-submit{width:100%;height:46px;background:var(--maroon);border:none;border-radius:9px;color:#fff;font-size:13.5px;font-weight:600;font-family:'Outfit',sans-serif;cursor:pointer;transition:var(--trans);display:flex;align-items:center;justify-content:center;gap:8px;letter-spacing:.02em;}
.btn-submit:hover{background:var(--maroon-dk);box-shadow:0 6px 20px var(--maroon-glow);transform:translateY(-1px);}
.btn-submit:active{transform:translateY(0);}
.priv{display:flex;align-items:flex-start;gap:8px;margin-top:12px;padding:11px 13px;background:var(--grey-50);border-radius:7px;border:1px solid var(--grey-100);}
.priv-txt{font-size:11px;color:var(--grey-400);line-height:1.55;}
.priv-txt strong{color:var(--grey-600);}

/* FOOTER */
.footer{background:var(--grey-900);border-top:1px solid rgba(255,255,255,.06);padding:20px 40px;display:flex;align-items:center;justify-content:space-between;}
.footer-txt{font-size:11px;color:rgba(255,255,255,.3);}
.footer-logo{height:22px;width:auto;opacity:.35;}
@media(max-width:640px){.footer{padding:16px;flex-direction:column;gap:8px;text-align:center;}}

/* Animations */
@keyframes up{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:translateY(0)}}
.hero{animation:up .5s ease both;}
.stats-row{animation:up .5s .08s ease both;}
.divider{animation:up .5s .1s ease both;}
.g-grid{animation:up .5s .12s ease both;}
.form-card{animation:up .5s .05s ease both;}
</style>
</head>
<body>

<!-- TOP BAR -->
<div class="topbar">
  <div class="topbar-l"><?php echo $T['topbar_label'];?></div>
  <div class="topbar-links">
    <a href="https://wa.me/628813236918" target="_blank" class="tlink wa">
      <svg width="10" height="10" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
      WhatsApp
    </a>
    <a href="mailto:compliance@eclectic.co.id" class="tlink em">
      <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 7L2 7"/></svg>
      compliance@eclectic.co.id
    </a>
    <!-- Language switcher -->
    <a href="<?php echo $switch_url;?>" class="lang-switch">
      <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
      <?php echo $T['switch_lbl'];?>
    </a>
  </div>
</div>

<!-- HEADER -->
<header class="header">
  <div class="logo">
    <img src="/lapor-assets/Company_LOGO.png" alt="Eclectic Consulting">
  </div>
  <div class="hdr-right">
    <div class="live-badge">
      <span class="live-dot"></span>
      <span><?php echo $T['badge'];?></span>
    </div>
  </div>
</header>

<!-- MAIN -->
<div class="main">

  <!-- LEFT -->
  <div class="panel-left">
    <div class="hero">
      <div class="eyebrow"><?php echo $T['eyebrow'];?></div>
      <h1>
        <span><?php echo $T['h1_line1'];?></span>
        <em><?php echo $T['h1_em'];?></em>
      </h1>
      <p><?php echo $T['hero_p'];?></p>
    </div>

    <div class="stats-row">
      <div class="stat"><div class="stat-num">100%</div><div class="stat-lbl"><?php echo $T['stat1_lbl'];?></div></div>
      <div class="stat"><div class="stat-num"><?php echo $T['stat2_num'];?></div><div class="stat-lbl"><?php echo $T['stat2_lbl'];?></div></div>
      <div class="stat"><div class="stat-num"><?php echo $T['stat3_num'];?></div><div class="stat-lbl"><?php echo $T['stat3_lbl'];?></div></div>
    </div>

    <div class="divider"><?php echo $T['divider'];?></div>

    <div class="g-grid">
      <div class="g-card"><div class="g-icon">🔒</div><div class="g-title"><?php echo $T['g1_title'];?></div><div class="g-desc"><?php echo $T['g1_desc'];?></div></div>
      <div class="g-card"><div class="g-icon">⚖️</div><div class="g-title"><?php echo $T['g2_title'];?></div><div class="g-desc"><?php echo $T['g2_desc'];?></div></div>
      <div class="g-card"><div class="g-icon">🛡️</div><div class="g-title"><?php echo $T['g3_title'];?></div><div class="g-desc"><?php echo $T['g3_desc'];?></div></div>
      <div class="g-card"><div class="g-icon">📋</div><div class="g-title"><?php echo $T['g4_title'];?></div><div class="g-desc"><?php echo $T['g4_desc'];?></div></div>
    </div>
  </div>

  <!-- RIGHT / FORM -->
  <div class="panel-right">
    <div class="form-card">
      <div class="form-hdr">
        <div class="fh-title"><?php echo $T['form_title'];?></div>
        <div class="fh-sub"><?php echo $T['form_sub'];?></div>
      </div>
      <div class="form-body">

        <?php if($msg): ?>
        <div class="alert <?php echo $mtype;?>">
          <span><?php echo $mtype==='success'?'✅':'⚠️';?></span>
          <span><?php echo e($msg);?></span>
        </div>
        <?php endif; ?>

        <form method="POST" action="<?php echo e(route('lapor.submit', absolute: false)); ?>" enctype="multipart/form-data" autocomplete="off">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="captcha_token" value="<?php echo e($captchaToken); ?>">

          <div class="fsec">
            <div class="fsec-lbl"><span class="fsec-num">1</span> <?php echo $T['sec1_lbl'];?> <span style="font-weight:400;color:var(--grey-300);font-size:9px;margin-left:4px"><?php echo $T['sec1_opt'];?></span></div>
            <div class="fg">
              <label><?php echo $T['f_name'];?> <span class="opt"><?php echo $T['f_name_opt'];?></span></label>
              <input type="text" name="nama_pelapor" value="<?php echo e($fields['nama_pelapor']??'');?>" placeholder="<?php echo $T['f_name_ph'];?>">
            </div>
            <div class="fg">
              <label><?php echo $T['f_contact'];?> <span class="opt"><?php echo $T['f_contact_opt'];?></span></label>
              <input type="text" name="kontak" value="<?php echo e($fields['kontak']??'');?>" placeholder="<?php echo $T['f_contact_ph'];?>">
            </div>
          </div>

          <div class="fsec">
            <div class="fsec-lbl"><span class="fsec-num">2</span> <?php echo $T['sec2_lbl'];?></div>
            <div class="fg">
              <label><?php echo $T['f_reported'];?> <span class="req">*</span></label>
              <input type="text" name="nama_terlapor" required value="<?php echo e($fields['nama_terlapor']??'');?>" placeholder="<?php echo $T['f_reported_ph'];?>">
            </div>
            <div class="fg">
              <label><?php echo $T['f_chrono'];?> <span class="req">*</span></label>
              <textarea name="kronologi" required placeholder="<?php echo $T['f_chrono_ph'];?>"><?php echo e($fields['kronologi']??'');?></textarea>
            </div>
          </div>

          <div class="fsec">
            <div class="fsec-lbl"><span class="fsec-num">3</span> <?php echo $T['sec3_lbl'];?> <span style="font-weight:400;color:var(--grey-300);font-size:9px;margin-left:4px"><?php echo $T['sec3_opt'];?></span></div>
            <div class="fg">
              <div class="fdrop" id="fdrop">
                <input type="file" name="bukti" onchange="updateFile(this)">
                <div class="fdrop-icon">📎</div>
                <div class="fdrop-txt" id="flabel"><?php echo $T['f_file_label'];?></div>
                <div class="fdrop-hint"><?php echo $T['f_file_hint'];?></div>
              </div>
            </div>
          </div>

          <div class="fsec" style="margin-bottom:18px">
            <div class="fsec-lbl"><span class="fsec-num">4</span> <?php echo $T['sec4_lbl'];?></div>
            <div class="fg">
              <label><?php echo $T['f_captcha'];?> <span class="req">*</span></label>
              <div class="cap-row">
                <div class="cap-box"><?php echo $captcha;?></div>
                <input type="text" name="captcha" required placeholder="<?php echo $T['f_captcha_ph'];?>" inputmode="numeric" maxlength="4">
              </div>
            </div>
          </div>

          <button type="submit" class="btn-submit">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M22 2L11 13"/><path d="M22 2L15 22 11 13 2 9l20-7z"/></svg>
            <?php echo $T['btn_submit'];?>
          </button>

          <div class="priv">
            <span style="font-size:14px;flex-shrink:0;margin-top:1px">🔒</span>
            <div class="priv-txt"><?php echo $T['priv_txt'];?></div>
          </div>

        </form>
      </div>
    </div>
  </div>

</div>

<!-- FOOTER -->
<footer class="footer">
  <div class="footer-txt">&copy; <?php echo date('Y');?> Eclectic Consulting &nbsp;&middot;&nbsp; <?php echo $T['footer_txt'];?></div>
  <img src="/lapor-assets/Company_LOGO.png" alt="Eclectic Consulting" class="footer-logo">
</footer>

<script>
var fileLabelDefault = <?php echo json_encode($T['f_file_label']);?>;
function updateFile(i){
  var el=document.getElementById('flabel');
  if(!i.files || !i.files.length){
    el.innerHTML=fileLabelDefault;
    return;
  }
  var name=document.createElement('strong');
  name.textContent=i.files[0].name;
  el.replaceChildren('✅ ', name);
}
var fd=document.getElementById('fdrop');
if(fd){
  fd.addEventListener('dragover',function(e){e.preventDefault();fd.style.borderColor='var(--maroon)';fd.style.background='var(--maroon-lt)';});
  fd.addEventListener('dragleave',function(){fd.style.borderColor='';fd.style.background='';});
  fd.addEventListener('drop',function(){fd.style.borderColor='';fd.style.background='';});
}
</script>
</body>
</html>