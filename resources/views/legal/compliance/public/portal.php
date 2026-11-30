<?php
$timeAgo = static function ($value): string {
    $timestamp = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', (string) $value, new DateTimeZone('PRC'));
    if ($timestamp === false) {
        return '—';
    }
    $delta = time() - $timestamp->getTimestamp();
    return match (true) {
        $delta < 60 => 'just now',
        $delta < 3600 => (int) floor($delta / 60).' min ago',
        $delta < 86400 => (int) floor($delta / 3600).' hr ago',
        $delta < 604800 => (int) floor($delta / 86400).' days ago',
        default => $timestamp->format('d M Y'),
    };
};
$severityBadge = static fn ($severity) => match ($severity) {
    'critical' => '<span class="badge badge-critical">CRITICAL</span>',
    'warning' => '<span class="badge badge-warning">WARNING</span>',
    default => '<span class="badge badge-info">INFO</span>',
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php
    $titles = [
        'home'       => 'Home — Compliance Portal',
        'knowledge'  => 'Knowledge Base',
        'article'    => ($article['title'] ?? 'Article'),
        'rules'      => 'Do & Don\'t Rules',
        'curriculum' => 'Training Curriculum',
        'search'     => 'Search Results',
    ];
    echo e($titles[$page] ?? 'Compliance Portal');
?> | Eclectic Compliance Portal</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;500;600;700&family=DM+Serif+Display&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo e(asset('assets/compliance-public/portal.css')); ?>">
<link rel="icon" href="<?php echo e(asset('assets/compliance-public/favicon.ico')); ?>">
</head>
<body>

<!-- ── Alert Strip ────────────────────────────────────────────── -->
<div class="alert-strip">
 
</div>

<!-- ── Topbar ─────────────────────────────────────────────────── -->
<nav class="topbar">
  <div class="topbar-inner">
    <a href="<?php echo e($portalUrl); ?>" class="topbar-brand">
      <img src="<?php echo e(asset('assets/compliance-public/logo.png')); ?>" alt="Eclectic">
      <span style="display:none"></span>
      <div>
      
      </div>
    </a>

    <div class="topbar-nav">
      <a href="<?php echo e($portalUrl); ?>?page=home"       class="<?php echo $page==='home'      ?'active':''; ?>">🏠 Home</a>
      <a href="<?php echo e($portalUrl); ?>?page=knowledge"  class="<?php echo $page==='knowledge' ?'active':''; ?>">📚 Knowledge Base</a>
      <a href="<?php echo e($portalUrl); ?>?page=rules"      class="<?php echo $page==='rules'     ?'active':''; ?>">⚖️ Do & Don't</a>
      <a href="<?php echo e($portalUrl); ?>?page=curriculum" class="<?php echo $page==='curriculum'?'active':''; ?>">🗓️ Training Curriculum</a>
    </div>

    <form action="<?php echo e($portalUrl); ?>" method="GET" style="margin-left:auto;">
      <input type="hidden" name="page" value="search">
      <div class="topbar-search">
        <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="white">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
        </svg>
        <input type="text" name="q" placeholder="Search articles, rules…"
               value="<?php echo e($search_q); ?>">
      </div>
    </form>
  </div>
</nav>

<!-- ══════════════════════════════════════════════════════════
     PAGES
══════════════════════════════════════════════════════════ -->
<div class="page-wrap">
<?php

// ════════════════════════════════════════════════════════════
//  HOME PAGE
// ════════════════════════════════════════════════════════════
if ($page === 'home'):
?>

<!-- Hero -->
<div class="hero">
  <div class="hero-badge">⚡ SALES COMPLIANCE PROGRAM 2026</div>
  <h1>Know the Rules.<br>Work with <em>Integrity</em>.</h1>
  <p>Your complete compliance reference for sales operations — covering ethics, pricing, SAP, and reporting. Two clicks to any policy.</p>
  <div class="hero-stats">
    <div>
      <span class="hero-stat-num"><?php echo $stats['articles']; ?></span>
      <span class="hero-stat-label">Knowledge Articles</span>
    </div>
    <div>
      <span class="hero-stat-num"><?php echo $stats['rules']; ?></span>
      <span class="hero-stat-label">Compliance Rules</span>
    </div>
    <div>
      <span class="hero-stat-num"><?php echo $stats['completed']; ?>/<?php echo $stats['sessions']; ?></span>
      <span class="hero-stat-label">Sessions Done</span>
    </div>
    <div>
      <span class="hero-stat-num"><?php echo $categories->count(); ?></span>
      <span class="hero-stat-label">Key Areas</span>
    </div>
  </div>
</div>

<!-- Compliance Alerts -->
<div class="section-head">
  <div><h2>⚠️ Critical Compliance Rules</h2><p>Non-negotiable. Zero tolerance. Always in effect.</p></div>
</div>
<div class="compliance-grid">
<?php foreach ($compliance_items as $ci):
    $ct = $ci['color_type'];
?>
  <div class="compliance-card <?php echo e($ct); ?>">
    <div class="cc-icon"><?php echo e($ci['icon']); ?></div>
    <div>
      <div class="cc-title"><?php echo e($ci['title']); ?></div>
      <div class="cc-desc"><?php echo e($ci['description']); ?></div>
    </div>
  </div>
<?php endforeach; ?>
</div>

<!-- Category Grid -->
<div class="section-head">
  <div><h2>Browse by Category</h2><p>Navigate directly to what you need.</p></div>
</div>
<div class="cat-grid">
<?php foreach ($categories as $cat):
    $count = ($articlesByCategory[$cat['id']] ?? collect())->count();
?>
  <a href="<?php echo e($portalUrl); ?>?page=knowledge&cat=<?php echo e($cat['slug']); ?>" class="cat-card"
     style="border-top-color:<?php echo e($cat['color']); ?>">
    <div class="cat-icon-wrap" style="background:<?php echo e($cat['color']); ?>22;">
      <?php echo e($cat['icon']); ?>
    </div>
    <div class="cat-name"><?php echo e($cat['name']); ?></div>
    <div class="cat-desc"><?php echo e($cat['description']); ?></div>
    <div class="cat-count" style="color:<?php echo e($cat['color']); ?>">
      <?php echo $count; ?> article<?php echo $count!=1?'s':''; ?>
    </div>
  </a>
<?php endforeach; ?>
</div>

<!-- Featured Articles -->
<div class="section-head">
  <div><h2>Featured Articles</h2><p>Most important reads for every sales team member.</p></div>
  <a href="<?php echo e($portalUrl); ?>?page=knowledge">View all →</a>
</div>
<div class="article-list">
<?php foreach ($featured_articles as $art): ?>
  <a href="<?php echo e($portalUrl); ?>?page=article&id=<?php echo $art['id']; ?>" class="article-item">
    <div class="ai-icon" style="background:<?php echo e($art['cat_color']); ?>22;">
      <?php echo e($art['cat_icon']); ?>
    </div>
    <div style="flex:1;">
      <div class="ai-title"><?php echo e($art['title']); ?></div>
      <div class="ai-summary"><?php echo e($art['summary']); ?></div>
      <div class="ai-meta">
        <span style="background:<?php echo e($art['cat_color']); ?>22;color:<?php echo e($art['cat_color']); ?>;padding:2px 8px;border-radius:4px;font-weight:600;">
          <?php echo e($art['cat_icon']).' '.e($art['cat_name']); ?>
        </span>
        <span>Updated <?php echo $timeAgo($art['updated_at']); ?></span>
        <span>👁 <?php echo number_format($art['views']); ?> views</span>
      </div>
    </div>
    <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="#94A3B8" style="flex-shrink:0;margin-top:2px;">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
    </svg>
  </a>
<?php endforeach; ?>
</div>

<?php if (!empty($upcoming)): ?>
<!-- Upcoming Sessions -->
<div class="section-head" style="margin-top:32px;">
  <div><h2>📅 Upcoming Training Sessions</h2><p>Click any session for details, meeting link & recording.</p></div>
  <a href="<?php echo e($portalUrl); ?>?page=curriculum">Full curriculum →</a>
</div>
<div class="session-list">
<?php foreach ($upcoming as $s):
    $d = date('d', strtotime($s['session_date']));
    $m = date('M', strtotime($s['session_date']));
    $day_full = date('l, d F Y', strtotime($s['session_date']));
    $type_label = $s['session_type'] === 'afternoon' ? '🌤 AFTERNOON' : '🌅 MORNING';
?>
  <div class="session-item" role="button" tabindex="0"
    data-session="<?php echo htmlspecialchars(json_encode([
      'title'         => $s['title'],
      'description'   => $s['description'],
      'date'          => $day_full,
      'time'          => substr((string) $s['start_time'],0,5).'–'.substr((string) $s['end_time'],0,5),
      'duration'      => $s['duration_min'],
      'type'          => $s['session_type'],
      'status'        => $s['status'],
      'facilitator'   => $s['facilitator'] ?? '',
      'location'      => $s['location']    ?? '',
      'notes'         => $s['notes']       ?? '',
      'meeting_url'   => $s['meeting_url'] ?? '',
      'recording_url' => $s['recording_url'] ?? '',
      'material_url'  => $s['material_url']  ?? '',
    ], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES); ?>">
    <div class="session-date-block">
      <div class="sdb-day"><?php echo $d; ?></div>
      <div class="sdb-month"><?php echo $m; ?></div>
      <div class="sdb-type"><?php echo $s['session_type'] === 'afternoon' ? 'PM' : 'AM'; ?></div>
    </div>
    <div class="session-body">
      <div class="sb-type" style="color:var(--teal)"><?php echo $type_label; ?></div>
      <div class="sb-title"><?php echo e($s['title']); ?></div>
      <div class="sb-desc"><?php echo e(mb_substr((string) $s['description'],0,100)); ?>…</div>
      <div class="sb-meta">
        <span>🕐 <?php echo substr((string) $s['start_time'],0,5).'–'.substr((string) $s['end_time'],0,5); ?></span>
        <span>⏱ <?php echo $s['duration_min']; ?> min</span>
        <?php if ($s['facilitator']): ?><span>👤 <?php echo e($s['facilitator']); ?></span><?php endif; ?>
      </div>
    </div>
    <div class="session-actions">
      <span class="session-badge upcoming">UPCOMING</span>
      <span style="font-size:11px;color:var(--teal);font-weight:600;">View Details →</span>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php endif; ?>

<?php // ════════════════════════════════════════════════════
//  KNOWLEDGE BASE PAGE
// ════════════════════════════════════════════════════════
elseif ($page === 'knowledge'):
?>
<div class="section-head">
  <div>
    <h2>📚 Knowledge Base</h2>
    <p>All compliance articles — business ethics, pricing, SAP, and reporting.</p>
  </div>
</div>

<div class="two-col">

  <!-- Konten utama — selalu pertama di DOM agar mobile tampil langsung di atas -->
  <div style="order:2;">
    <?php if ($active_cat): ?>
    <div style="display:flex;align-items:center;gap:10px;margin-bottom:20px;padding:14px 18px;border-radius:var(--radius);border-left:4px solid <?php echo e($active_cat['color']); ?>;background:<?php echo e($active_cat['color']); ?>11;">
      <span style="font-size:22px;"><?php echo e($active_cat['icon']); ?></span>
      <div>
        <div style="font-size:14px;font-weight:600;color:var(--navy);"><?php echo e($active_cat['name']); ?></div>
        <div style="font-size:12px;color:var(--gray-600);"><?php echo e($active_cat['description']); ?></div>
      </div>
    </div>
    <?php endif; ?>

    <?php if (empty($articles)): ?>
    <div style="text-align:center;padding:48px;background:var(--white);border-radius:var(--radius);box-shadow:var(--shadow);">
      <div style="font-size:32px;margin-bottom:12px;">📭</div>
      <div style="color:var(--gray-600);">No articles found in this category.</div>
    </div>
    <?php else: ?>
    <div class="article-list">
    <?php foreach ($articles as $art): ?>
      <a href="<?php echo e($portalUrl); ?>?page=article&id=<?php echo $art['id']; ?>" class="article-item">
        <div class="ai-icon" style="background:<?php echo e($art['cat_color']); ?>22;">
          <?php echo e($art['cat_icon']); ?>
        </div>
        <div style="flex:1;">
          <div class="ai-title">
            <?php echo e($art['title']); ?>
            <?php if ($art['is_featured']): ?>
              <span class="badge badge-success" style="margin-left:8px;font-size:9px;">FEATURED</span>
            <?php endif; ?>
          </div>
          <div class="ai-summary"><?php echo e($art['summary']); ?></div>
          <div class="ai-meta">
            <span style="background:<?php echo e($art['cat_color']); ?>22;color:<?php echo e($art['cat_color']); ?>;padding:2px 8px;border-radius:4px;font-weight:600;font-size:11px;">
              <?php echo e($art['cat_icon']).' '.e($art['cat_name']); ?>
            </span>
            <span>Updated <?php echo $timeAgo($art['updated_at']); ?></span>
            <span>👁 <?php echo number_format($art['views']); ?></span>
          </div>
        </div>
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="#94A3B8" style="flex-shrink:0;margin-top:2px;">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
        </svg>
      </a>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Categories & Quick Links mobile — muncul di bawah artikel -->
    <div class="mobile-only-section" style="margin-top:24px;">
      <div style="margin-bottom:12px;background:var(--navy);border-radius:var(--radius);padding:18px;color:#fff;">
        <div style="font-size:11px;font-weight:700;letter-spacing:.5px;color:#5EEAD4;margin-bottom:10px;">QUICK LINKS</div>
        <a href="<?php echo e($portalUrl); ?>?page=rules"      style="display:block;color:rgba(255,255,255,.7);font-size:12px;text-decoration:none;padding:5px 0;border-bottom:1px solid rgba(255,255,255,.06);">⚖️ Do & Don't Rules</a>
        <a href="<?php echo e($portalUrl); ?>?page=curriculum" style="display:block;color:rgba(255,255,255,.7);font-size:12px;text-decoration:none;padding:5px 0;border-bottom:1px solid rgba(255,255,255,.06);">🗓️ Training Schedule</a>
        <a href="https://lapor.eclectic.co.id" target="_blank" rel="noopener noreferrer" style="display:block;color:rgba(255,255,255,.7);font-size:12px;text-decoration:none;padding:5px 0;">📢 Whistleblower Portal</a>
      </div>
      <div class="sidebar-nav">
        <div class="sn-head">CATEGORIES</div>
        <a href="<?php echo e($portalUrl); ?>?page=knowledge" class="<?php echo !$active_cat?'active':''; ?>">
          <span class="sn-icon">📋</span> All Articles
        </a>
        <?php foreach ($categories as $cat):
            $cnt2 = ($articlesByCategory[$cat['id']] ?? collect())->count();
        ?>
        <a href="<?php echo e($portalUrl); ?>?page=knowledge&cat=<?php echo e($cat['slug']); ?>"
           class="<?php echo ($active_cat && $active_cat['id']==$cat['id'])?'active':''; ?>"
           style="<?php echo ($active_cat && $active_cat['id']==$cat['id'])?"border-left-color:{$cat['color']};color:{$cat['color']};background:{$cat['color']}15;":""; ?>">
          <span class="sn-icon"><?php echo e($cat['icon']); ?></span>
          <?php echo e($cat['name']); ?>
          <span style="margin-left:auto;font-size:10px;background:var(--gray-100);color:var(--gray-600);padding:1px 7px;border-radius:10px;"><?php echo $cnt2; ?></span>
        </a>
        <?php endforeach; ?>
      </div>
    </div>

  </div>

  <!-- Sidebar desktop — order:1 agar tampil di kiri di desktop, hidden di mobile -->
  <div class="sidebar-sticky hidden-mobile" style="order:1;">
    <div class="sidebar-nav">
      <div class="sn-head">CATEGORIES</div>
      <a href="<?php echo e($portalUrl); ?>?page=knowledge" class="<?php echo !$active_cat?'active':''; ?>">
        <span class="sn-icon">📋</span> All Articles
      </a>
      <?php foreach ($categories as $cat):
          $cnt = ($articlesByCategory[$cat['id']] ?? collect())->count();
      ?>
      <a href="<?php echo e($portalUrl); ?>?page=knowledge&cat=<?php echo e($cat['slug']); ?>"
         class="<?php echo ($active_cat && $active_cat['id']==$cat['id'])?'active':''; ?>"
         style="<?php echo ($active_cat && $active_cat['id']==$cat['id'])?"border-left-color:{$cat['color']};color:{$cat['color']};background:{$cat['color']}15;":""; ?>">
        <span class="sn-icon"><?php echo e($cat['icon']); ?></span>
        <?php echo e($cat['name']); ?>
        <span style="margin-left:auto;font-size:10px;background:var(--gray-100);color:var(--gray-600);padding:1px 7px;border-radius:10px;"><?php echo $cnt; ?></span>
      </a>
      <?php endforeach; ?>
    </div>
    <div style="margin-top:16px;background:var(--navy);border-radius:var(--radius);padding:18px;color:#fff;">
      <div style="font-size:11px;font-weight:700;letter-spacing:.5px;color:#5EEAD4;margin-bottom:10px;">QUICK LINKS</div>
      <a href="<?php echo e($portalUrl); ?>?page=rules"      style="display:block;color:rgba(255,255,255,.7);font-size:12px;text-decoration:none;padding:5px 0;border-bottom:1px solid rgba(255,255,255,.06);">⚖️ Do & Don't Rules</a>
      <a href="<?php echo e($portalUrl); ?>?page=curriculum" style="display:block;color:rgba(255,255,255,.7);font-size:12px;text-decoration:none;padding:5px 0;border-bottom:1px solid rgba(255,255,255,.06);">🗓️ Training Schedule</a>
      <a href="https://lapor.eclectic.co.id" target="_blank" rel="noopener noreferrer" style="display:block;color:rgba(255,255,255,.7);font-size:12px;text-decoration:none;padding:5px 0;">📢 Whistleblower Portal</a>
    </div>
  </div>

</div>

<?php // ════════════════════════════════════════════════════
//  ARTICLE DETAIL
// ════════════════════════════════════════════════════════
elseif ($page === 'article' && $article):
?>
<div style="margin-bottom:14px;">
  <a href="<?php echo e($portalUrl); ?>?page=knowledge" style="font-size:12px;color:var(--teal);text-decoration:none;">← Back to Knowledge Base</a>
  <span style="color:var(--gray-400);margin:0 8px;">/</span>
  <a href="<?php echo e($portalUrl); ?>?page=knowledge&cat=<?php echo e($article['cat_slug']); ?>" style="font-size:12px;color:var(--teal);text-decoration:none;"><?php echo e($article['cat_name']); ?></a>
</div>

<div class="two-col">
  <!-- Sidebar: tampil di kiri (desktop), disembunyikan di mobile -->
  <div class="sidebar-sticky hidden-mobile">
    <div class="sidebar-nav">
      <div class="sn-head">IN THIS SECTION</div>
      <?php foreach ($categories as $cat):
          $cat_arts = ($articlesByCategory[$cat['id']] ?? []);
          foreach ($cat_arts as $ca):
      ?>
      <a href="<?php echo e($portalUrl); ?>?page=article&id=<?php echo $ca['id']; ?>" class="<?php echo $ca['id']==$article['id']?'active':''; ?>" style="font-size:12px;<?php echo $ca['id']==$article['id']?"border-left-color:{$article['cat_color']};":""; ?>">
        <?php echo e(substr($ca['title'],0,42)); ?><?php echo strlen($ca['title'])>42?'…':''; ?>
      </a>
      <?php endforeach; endforeach; ?>
    </div>
  </div>

  <div>
    <div class="article-detail">
      <div class="article-header">
        <div class="ah-cat" style="background:<?php echo e($article['cat_color']); ?>22;color:<?php echo e($article['cat_color']); ?>;">
          <?php echo e($article['cat_icon']); ?> <?php echo e($article['cat_name']); ?>
        </div>
        <h1><?php echo e($article['title']); ?></h1>
        <div class="ah-meta">
          <span>📅 Updated <?php echo date('d M Y', strtotime($article['updated_at'])); ?></span>
          <span>👁 <?php echo number_format($article['views']); ?> views</span>
          <?php if ($article['updated_by']): ?>
          <span>✍️ <?php echo e($article['updated_by']); ?></span>
          <?php endif; ?>
        </div>
      </div>
      <div class="article-body">
        <?php echo $article['content']; ?>
        <?php if ($article['tags']): ?>
        <div style="margin-top:28px;padding-top:16px;border-top:1px solid var(--gray-100);">
          <span style="font-size:11px;color:var(--gray-400);font-weight:600;letter-spacing:.4px;">TAGS: </span>
          <?php foreach (explode(',', $article['tags']) as $tag): ?>
          <span style="background:var(--gray-100);color:var(--gray-600);padding:3px 9px;border-radius:4px;font-size:11px;margin:2px;"><?php echo e(trim($tag)); ?></span>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <?php if (!empty($related)): ?>
    <div class="section-head" style="margin-top:28px;">
      <div><h2>Related Articles</h2></div>
      <a href="<?php echo e($portalUrl); ?>?page=knowledge&cat=<?php echo e($article['cat_slug']); ?>">View all →</a>
    </div>
    <div class="article-list">
    <?php foreach ($related as $r): ?>
      <a href="<?php echo e($portalUrl); ?>?page=article&id=<?php echo $r['id']; ?>" class="article-item">
        <div class="ai-icon" style="background:<?php echo e($r['cat_color']); ?>22;"><?php echo e($r['cat_icon']); ?></div>
        <div>
          <div class="ai-title"><?php echo e($r['title']); ?></div>
          <div class="ai-meta">
            <span>Updated <?php echo $timeAgo($r['updated_at']); ?></span>
          </div>
        </div>
        <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="#94A3B8" style="flex-shrink:0;">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
        </svg>
      </a>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- In This Section: hanya tampil di mobile, di bawah artikel -->
    <div class="mobile-only-section" style="margin-top:24px;">
      <div class="sidebar-nav">
        <div class="sn-head">IN THIS SECTION</div>
        <?php foreach ($categories as $cat):
            $cat_arts2 = ($articlesByCategory[$cat['id']] ?? []);
            foreach ($cat_arts2 as $ca):
        ?>
        <a href="<?php echo e($portalUrl); ?>?page=article&id=<?php echo $ca['id']; ?>" class="<?php echo $ca['id']==$article['id']?'active':''; ?>" style="font-size:12px;<?php echo $ca['id']==$article['id']?"border-left-color:{$article['cat_color']};":""; ?>">
          <?php echo e(substr($ca['title'],0,42)); ?><?php echo strlen($ca['title'])>42?'…':''; ?>
        </a>
        <?php endforeach; endforeach; ?>
      </div>
    </div>

  </div>
</div>

<?php // ════════════════════════════════════════════════════
//  DO & DON'T RULES
// ════════════════════════════════════════════════════════
elseif ($page === 'rules'):
?>
<div class="section-head">
  <div>
    <h2>⚖️ Do & Don't Rules</h2>
    <p>Clear, practical rules for every sales interaction. Know them. Follow them.</p>
  </div>
</div>

<div style="background:linear-gradient(135deg,var(--navy) 0%,#112240 100%);border-radius:var(--radius);padding:20px 24px;margin-bottom:24px;display:flex;gap:24px;flex-wrap:wrap;">
  <div style="flex:1;min-width:200px;">
    <div style="font-size:11px;font-weight:700;letter-spacing:.5px;color:#5EEAD4;margin-bottom:4px;">✅ <?php echo count($dos); ?> COMPLIANCE RULES</div>
    <div style="font-size:12px;color:rgba(255,255,255,.55);">Actions that protect you and the company</div>
  </div>
  <div style="flex:1;min-width:200px;">
    <div style="font-size:11px;font-weight:700;letter-spacing:.5px;color:#FCA5A5;margin-bottom:4px;">🚫 <?php echo count($donts); ?> VIOLATION RULES</div>
    <div style="font-size:12px;color:rgba(255,255,255,.55);">Actions that lead to disciplinary action</div>
  </div>
  <div style="align-self:center;">
    <a href="https://lapor.eclectic.co.id" target="_blank"
       style="background:#DC2626;color:#fff;border-radius:8px;padding:8px 16px;font-size:12px;font-weight:600;text-decoration:none;display:inline-flex;align-items:center;gap:6px;">
      📢 Report a Violation
    </a>
  </div>
</div>

<div class="rules-grid">
  <!-- DO Column -->
  <div class="rules-col do">
    <div class="rules-col-head">
      <span style="background:rgba(255,255,255,.15);border-radius:50%;width:28px;height:28px;display:flex;align-items:center;justify-content:center;">✓</span>
      YOU SHOULD DO
    </div>
    <?php foreach ($dos as $rule): ?>
    <div class="rule-item">
      <div class="ri-bullet">✓</div>
      <div>
        <div class="ri-title"><?php echo e($rule['title']); ?></div>
        <div class="ri-desc"><?php echo e($rule['description']); ?></div>
        <?php if ($rule['cat_name']): ?>
        <div style="margin-top:6px;font-size:10px;color:var(--teal);font-weight:600;background:var(--teal-lt);display:inline-block;padding:2px 8px;border-radius:4px;">
          <?php echo e($rule['cat_name']); ?>
        </div>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- DON'T Column -->
  <div class="rules-col dont">
    <div class="rules-col-head">
      <span style="background:rgba(255,255,255,.15);border-radius:50%;width:28px;height:28px;display:flex;align-items:center;justify-content:center;">✗</span>
      YOU MUST NOT DO
    </div>
    <?php foreach ($donts as $rule): ?>
    <div class="rule-item">
      <div class="ri-bullet">✗</div>
      <div>
        <div class="ri-title"><?php echo e($rule['title']); ?></div>
        <div class="ri-desc"><?php echo e($rule['description']); ?></div>
        <div style="margin-top:6px;display:flex;gap:6px;align-items:center;">
          <?php echo $severityBadge($rule['severity']); ?>
          <?php if ($rule['cat_name']): ?>
          <span style="font-size:10px;color:var(--gray-400);"><?php echo e($rule['cat_name']); ?></span>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<?php // ════════════════════════════════════════════════════
//  TRAINING CURRICULUM
// ════════════════════════════════════════════════════════
elseif ($page === 'curriculum'):

    $by_period = [];
    foreach ($all_sessions as $s) {
        $period = date('F Y', strtotime($s['session_date']));
        $by_period[$period][] = $s;
    }
    $total = count($all_sessions);
    $done  = count(array_filter($all_sessions, fn($s) => $s['status']==='completed'));
    $pct   = $total ? round($done/$total*100) : 0;
?>
<div class="section-head">
  <div>
    <h2>🗓️ Training Curriculum</h2>
    <p>Sales Compliance Training — 2026. Every Friday, 30-minute sessions.</p>
  </div>
</div>

<!-- Stats Bar -->
<div class="curr-stats">
  <div class="curr-stat-card">
    <span class="csc-num"><?php echo $total; ?></span>
    <span class="csc-label">Total Sessions</span>
  </div>
  <div class="curr-stat-card">
    <span class="csc-num" style="color:#065F46;"><?php echo $done; ?></span>
    <span class="csc-label">Completed</span>
  </div>
  <div class="curr-stat-card">
    <span class="csc-num" style="color:#5B21B6;"><?php echo $total-$done; ?></span>
    <span class="csc-label">Remaining</span>
  </div>
  <div class="curr-stat-card">
    <span class="csc-num" style="color:var(--teal);"><?php echo $pct; ?>%</span>
    <span class="csc-label">Progress</span>
  </div>
</div>

<!-- Progress Bar -->
<div style="background:var(--white);border-radius:var(--radius);box-shadow:var(--shadow);padding:20px 24px;margin-bottom:28px;">
  <div style="display:flex;justify-content:space-between;margin-bottom:8px;">
    <span style="font-size:12px;font-weight:600;color:var(--gray-800);">Overall Progress</span>
    <span style="font-size:12px;color:var(--teal);font-weight:700;"><?php echo $done; ?> / <?php echo $total; ?> sessions completed</span>
  </div>
  <div style="height:8px;background:var(--gray-100);border-radius:20px;overflow:hidden;">
    <div style="height:100%;width:<?php echo $pct; ?>%;background:linear-gradient(90deg,var(--teal),#2DD4BF);border-radius:20px;transition:.5s;"></div>
  </div>
</div>

<!-- Session list grouped by period -->
<?php foreach ($by_period as $period => $sessions): ?>
<div class="period-header">
  <h2><?php echo e($period); ?></h2>
  <div class="period-divider"></div>
  <span style="font-size:12px;color:var(--gray-400);white-space:nowrap;">
    <?php echo count(array_filter($sessions, fn($s) => $s['status']==='completed')); ?> / <?php echo count($sessions); ?> done
  </span>
</div>

<div class="session-list">
<?php foreach ($sessions as $s):
    $d = date('d', strtotime($s['session_date']));
    $m = date('M', strtotime($s['session_date']));
    $day_full = date('l, d F Y', strtotime($s['session_date']));
    $type_label = $s['session_type'] === 'afternoon' ? '🌤 SAP SESSION (AFTERNOON)' : '🌅 COMPLIANCE SESSION (MORNING)';
    $type_color = $s['session_type'] === 'afternoon' ? 'var(--blue)' : 'var(--teal)';
?>
<div class="session-item <?php echo e($s['status']); ?>"
  role="button" tabindex="0" data-session="<?php echo htmlspecialchars(json_encode([
    'title'         => $s['title'],
    'description'   => $s['description'],
    'date'          => $day_full,
    'time'          => substr((string) $s['start_time'],0,5).'–'.substr((string) $s['end_time'],0,5),
    'duration'      => $s['duration_min'],
    'type'          => $s['session_type'],
    'status'        => $s['status'],
    'facilitator'   => $s['facilitator'] ?? '',
    'location'      => $s['location']    ?? '',
    'notes'         => $s['notes']       ?? '',
    'meeting_url'   => $s['meeting_url'] ?? '',
    'recording_url' => $s['recording_url'] ?? '',
    'material_url'  => $s['material_url']  ?? '',
  ], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES); ?>">
  <div class="session-date-block" style="<?php echo $s['status']==='completed' ? 'background:#065F46;' : ''; ?>">
    <div class="sdb-day"><?php echo $d; ?></div>
    <div class="sdb-month"><?php echo $m; ?></div>
    <div class="sdb-type"><?php echo $s['session_type'] === 'afternoon' ? 'PM' : 'AM'; ?></div>
  </div>
  <div class="session-body">
    <div class="sb-type" style="color:<?php echo $type_color; ?>"><?php echo $type_label; ?></div>
    <div class="sb-title"><?php echo e($s['title']); ?></div>
    <div class="sb-desc"><?php echo e($s['description']); ?></div>
    <div class="sb-meta">
      <span>🕐 <?php echo substr((string) $s['start_time'],0,5).'–'.substr((string) $s['end_time'],0,5); ?></span>
      <span>⏱ <?php echo $s['duration_min']; ?> min</span>
      <?php if ($s['facilitator']): ?><span>👤 <?php echo e($s['facilitator']); ?></span><?php endif; ?>
      <?php if ($s['location']): ?><span>📍 <?php echo e($s['location']); ?></span><?php endif; ?>
    </div>
    <?php if ($s['notes']): ?>
    <div style="margin-top:6px;font-size:11px;color:var(--gray-400);font-style:italic;">📝 <?php echo e($s['notes']); ?></div>
    <?php endif; ?>
  </div>
  <div class="session-actions">
    <span class="session-badge <?php echo e($s['status']); ?>">
      <?php echo strtoupper($s['status']); ?>
    </span>
    <span style="font-size:11px;color:var(--teal);font-weight:600;margin-top:4px;">View Details →</span>
  </div>
</div>
<?php endforeach; ?>
</div>
<?php endforeach; ?>

<?php // ════════════════════════════════════════════════════
//  SEARCH PAGE
// ════════════════════════════════════════════════════════
elseif ($page === 'search'):
?>
<div class="section-head">
  <div><h2>🔍 Search</h2><p>Search across all articles, rules, and training sessions.</p></div>
</div>

<div class="search-form">
  <form action="<?php echo e($portalUrl); ?>" method="GET">
    <input type="hidden" name="page" value="search">
    <div class="search-input-wrap">
      <input type="text" name="q" placeholder="Search compliance articles, rules, sessions…"
             value="<?php echo e($search_q); ?>" autofocus>
      <button type="submit">Search</button>
    </div>
  </form>
</div>

<?php if (strlen($search_q) < 2 && $search_q !== ''): ?>
<div style="color:var(--gray-600);padding:12px;">Please enter at least 2 characters.</div>

<?php elseif (!empty($search_results)): ?>
<div style="font-size:13px;color:var(--gray-600);margin-bottom:16px;">
  Found <strong><?php echo count($search_results); ?></strong> result<?php echo count($search_results)!=1?'s':''; ?> for "<strong><?php echo e($search_q); ?></strong>"
</div>
<?php foreach ($search_results as $r):
    $type_labels = ['article'=>'📄 Article','rule'=>'⚖️ Rule','session'=>'🗓️ Session','compliance'=>'⚠️ Compliance'];
    $type_colors = ['article'=>'var(--teal)','rule'=>'var(--red)','session'=>'var(--blue)','compliance'=>'var(--amber)'];
    $tl = $type_labels[$r['source_type']] ?? $r['source_type'];
    $tc = $type_colors[$r['source_type']] ?? 'var(--gray-400)';
    $snippet = mb_substr(strip_tags($r['body']), 0, 160);
    $hl_snippet = preg_replace('/('.preg_quote($search_q,'/').')/i', '<mark style="background:#FEF9C3;border-radius:3px;">$1</mark>', e($snippet));
    $hl_title   = preg_replace('/('.preg_quote($search_q,'/').')/i', '<mark style="background:#FEF9C3;border-radius:3px;">$1</mark>', e($r['title']));
?>
<a href="<?php echo e($r['url']); ?>" class="search-result">
  <div class="sr-type" style="color:<?php echo $tc; ?>"><?php echo $tl; ?></div>
  <div class="sr-title"><?php echo $hl_title; ?></div>
  <div class="sr-body"><?php echo $hl_snippet; ?>…</div>
</a>
<?php endforeach;

elseif ($search_q): ?>
<div style="text-align:center;padding:48px;background:var(--white);border-radius:var(--radius);box-shadow:var(--shadow);">
  <div style="font-size:32px;margin-bottom:12px;">🔍</div>
  <div style="font-size:15px;font-weight:600;color:var(--navy);margin-bottom:6px;">No results found</div>
  <div style="font-size:13px;color:var(--gray-600);">Try different keywords or browse articles directly.</div>
  <a href="<?php echo e($portalUrl); ?>?page=knowledge" style="display:inline-block;margin-top:16px;background:var(--teal);color:#fff;padding:8px 20px;border-radius:8px;text-decoration:none;font-size:13px;font-weight:600;">Browse Knowledge Base</a>
</div>
<?php endif; ?>

<?php endif; ?>
</div>

<!-- ── Footer ────────────────────────────────────────────── -->
<div class="footer">
  © <?php echo date('Y'); ?> Eclectic &nbsp;·&nbsp;
  <a href="<?php echo e(route('compliance.manage.index', [], false)); ?>">Admin Panel</a> &nbsp;·&nbsp;
  <a href="https://lapor.eclectic.co.id">Whistleblower</a> &nbsp;·&nbsp;
  All rights reserved.
</div>

<!-- ── Session Detail Modal ──────────────────────────────────── -->
<div class="smodal-backdrop" id="sessionModal">
  <div class="smodal" id="sessionModalBox" role="dialog" aria-modal="true" aria-labelledby="sm-title">

    <div class="smodal-header">
      <div class="smh-left">
        <div class="smh-date" id="sm-date-type"></div>
        <h3 id="sm-title"></h3>
        <span class="smodal-badge" id="sm-status"></span>
      </div>
      <button class="smodal-close" type="button" aria-label="Close session details">✕</button>
    </div>

    <div class="smodal-body">

      <!-- Meta grid -->
      <div class="smodal-meta" id="sm-meta-grid"></div>

      <!-- Description -->
      <div id="sm-desc-wrap">
        <div class="smodal-section-label">About this session</div>
        <div class="smodal-desc" id="sm-desc"></div>
      </div>

      <!-- Notes -->
      <div id="sm-notes-wrap" style="display:none;">
        <div class="smodal-section-label">Notes</div>
        <div class="smodal-desc" id="sm-notes" style="font-style:italic;color:var(--gray-500);"></div>
      </div>

      <!-- Links -->
      <div id="sm-links-wrap">
        <div class="smodal-section-label">Links & Resources</div>
        <div class="smodal-links" id="sm-links"></div>
      </div>

    </div>
  </div>
</div>

<script defer src="<?php echo e(asset('assets/compliance-public/portal.js')); ?>"></script>

</body>
</html>