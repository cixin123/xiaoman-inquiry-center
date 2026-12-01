<?php
// beta.22: no-referrer visits split by the first page, Android app referrers, in-app browsers by user agent, where the no-consent
// chain broke, and the 来源说明 note.
define('ABSPATH', __DIR__ . '/');
define('XI_HOST', 'fixture.example.invalid');
define('DAY_IN_SECONDS', 86400);
function sanitize_text_field($v) { return trim(strip_tags((string) $v)); }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function esc_url_raw($url, $protocols = null) { return $url; }
function wp_unslash($v) { return is_string($v) ? stripslashes($v) : $v; }
function wp_json_encode($v) { return json_encode($v); }
final class XI_Compatibility {
 static function packet($request) { $v = $request['xi_context'] ?? ''; return is_string($v) && $v !== '' && strlen($v) <= 24000 ? $v : ''; }
 static function history_valid($source) { $at = $source['at'] ?? 0; $now = microtime(true) * 1000; return is_numeric($at) && $at > 0 && $at <= $now && $now - $at < 30 * DAY_IN_SECONDS * 1000; }
}
require __DIR__ . '/../xiaoman-inquiry-center/inquiry-source.php';
require __DIR__ . '/../xiaoman-inquiry-center/request-attribution.php';
require __DIR__ . '/../xiaoman-inquiry-center/conversions.php';
$failures = 0;
function check($name, $ok) { global $failures; echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n"; if (!$ok) $failures++; }
$S = 'XI_Inquiry_Source_V1'; $A = 'XI_Request_Attribution_V1';
$home = 'https://fixture.example.invalid/'; $inner = 'https://fixture.example.invalid/fr/product/30hp-304-compact-tractor/';
$lab = function ($landing, $ref = '') { return XI_Inquiry_Source_V1::label(array('R4' => $landing, 'R3' => $ref)); };

// 1. No referrer: home page vs inner page.
check('no referrer on the home page: 直接访问（多为输入网址或书签）', $lab($home) === $S::DIRECT_HOME);
$homes = array('https://fixture.example.invalid', 'https://fixture.example.invalid/es/', 'https://fixture.example.invalid/es_ar/', 'https://fixture.example.invalid/pt-br/', 'https://fixture.example.invalid/?s=x');
check('language home pages count as home', count(array_filter($homes, function ($u) use ($lab, $S) { return $lab($u) === $S::DIRECT_HOME; })) === count($homes));
check('no referrer on an inner page: 来源未提供（多为 App 或邮件里的链接）', $lab($inner) === $S::DIRECT_INNER && $lab('https://fixture.example.invalid/products/') === $S::DIRECT_INNER && $lab('https://fixture.example.invalid/es/tractores/') === $S::DIRECT_INNER);
check('no landing at all stays 未知（未采集来源）', $lab('') === '未知（未采集来源）');

// 2. Android app referrers.
$apps = array('android-app://com.whatsapp/' => '聊天（WhatsApp）', 'android-app://org.telegram.messenger/' => '聊天（Telegram）', 'android-app://com.tencent.mm/' => '聊天（微信）',
 'android-app://com.google.android.gm/' => '邮件（Gmail）', 'android-app://com.microsoft.office.outlook/' => '邮件（Outlook）',
 'android-app://com.google.android.googlequicksearchbox/' => 'Google 自然搜索', 'android-app://com.facebook.katana/' => 'Facebook 社媒（付费/自然未确定）',
 'android-app://com.linkedin.android/' => 'LinkedIn 社媒（付费/自然未确定）', 'android-app://com.google.android.youtube' => 'YouTube 社媒（付费/自然未确定）',
 'android-app://com.example.catalog/' => '其他 App：com.example.catalog');
$bad = array(); foreach ($apps as $ref => $want) if (($got = $lab($inner, $ref)) !== $want) $bad[] = "$ref => $got";
check('Android apps are named' . ($bad ? ': ' . implode(' | ', $bad) : ''), !$bad);
check('an ad click from an app is still Google Ads', $lab($inner . '?gclid=X&campaign=sefk-x', 'android-app://com.google.android.googlequicksearchbox/') === 'Google Ads');
check('a malformed app referrer is not taken as an app', strpos($lab($inner, 'android-app://whatsapp/'), '聊天') !== 0);

// 3. Web mail, chat and LinkedIn sites, utm_source.
$web = array('https://mail.google.com/' => '邮件（Gmail）', 'https://mail.yahoo.com/' => '邮件（Yahoo Mail）', 'https://search.yahoo.com/' => 'Yahoo 搜索（广告/自然未确定）',
 'https://outlook.live.com/' => '邮件（Outlook）', 'https://web.whatsapp.com/' => '聊天（WhatsApp）', 'https://www.linkedin.com/' => 'LinkedIn 社媒（付费/自然未确定）',
 'https://lnkd.in/' => 'LinkedIn 社媒（付费/自然未确定）', 'https://www.google.com/' => 'Google 自然搜索');
$bad = array(); foreach ($web as $ref => $want) if (($got = $lab($inner, $ref)) !== $want) $bad[] = "$ref => $got";
check('web mail, chat and LinkedIn are named; Yahoo search and Google stay as before' . ($bad ? ': ' . implode(' | ', $bad) : ''), !$bad);
check('utm_source=whatsapp is chat', $lab($inner . '?utm_source=whatsapp') === '聊天（WhatsApp）');

// 4. In-app browsers by user agent.
$uas = array('Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 [FBAN/FBIOS;FBAV/470.0.0.0]' => 'Facebook',
 'Mozilla/5.0 (Linux; Android 14; SM-S918B Build/UP1A; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0 Mobile Safari/537.36 [FB_IAB/FB4A;FBAV/490.0]' => 'Facebook',
 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Instagram 350.0.0.0 (iPhone15,2; iOS 17_5; en_US)' => 'Instagram',
 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 [LinkedInApp]/9.29' => 'LinkedIn',
 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) GSA/350.0.0 Mobile/15E148 Safari/604.1' => 'Google',
 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36 MicroMessenger/8.0.50' => '微信',
 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 [FBAN/MessengerForiOS;FBAV/480.0]' => 'Messenger',
 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36' => '',
 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1' => '');
$bad = array(); foreach ($uas as $ua => $want) if (($got = $S::app_from_ua($ua)) !== $want) $bad[] = substr($ua, -40) . " => '$got'";
check('in-app browsers are recognised, ordinary browsers are not' . ($bad ? ': ' . implode(' | ', $bad) : ''), !$bad);

function submit($page, $request, $ua = '', $source = null) {
 $packet = array('_request' => $request); if ($source) $packet['_source'] = $source;
 return XI_Request_Attribution_V1::submission(array('xi_context' => json_encode($packet)), array('HTTP_REFERER' => $page, 'HTTP_USER_AGENT' => $ua));
}
$fb = 'Mozilla/5.0 (iPhone) Mobile/15E148 [FBAN/FBIOS;FBAV/470.0.0.0]'; $gsa = 'Mozilla/5.0 (iPhone) GSA/350.0.0 Mobile/15E148';
$a = submit($inner, array('landing_ad_url' => $inner, 'referrer' => '', 'consent_status' => 'rejected'), $fb);
check('no referrer inside the Facebook app: Facebook 社媒, in_app kept', ($a['source_label'] ?? '') === 'Facebook 社媒（付费/自然未确定）' && ($a['in_app'] ?? '') === 'Facebook' && ($a['source_platform'] ?? '') === 'meta_unspecified');
$a = submit($home, array('landing_ad_url' => $home, 'referrer' => '', 'consent_status' => 'accepted'), $gsa);
check('no referrer inside the Google app: Google 自然搜索', ($a['source_label'] ?? '') === 'Google 自然搜索' && ($a['source_platform'] ?? '') === 'google_organic');
$a = submit($inner, array('landing_ad_url' => $inner . '?gclid=X&campaign=sefk-x', 'referrer' => '', 'consent_status' => 'accepted'), $fb);
check('an ad click inside an app stays Google Ads', ($a['source_label'] ?? '') === 'Google Ads' && empty($a['in_app']));
$a = submit($inner, array('landing_ad_url' => $inner, 'referrer' => 'https://www.google.com/', 'consent_status' => 'accepted'), $fb);
check('a real referrer wins over the user agent', ($a['source_label'] ?? '') === 'Google 自然搜索' && empty($a['in_app']));
$a = submit($inner, array('landing_ad_url' => $inner, 'referrer' => '', 'consent_status' => 'accepted'), 'Mozilla/5.0 (Windows NT 10.0) Chrome/131.0');
check('no referrer in an ordinary browser on an inner page: 来源未提供', ($a['source_label'] ?? '') === $S::DIRECT_INNER && ($a['source_platform'] ?? '') === 'direct_or_unknown');
$a = submit($home, array('landing_ad_url' => $home, 'referrer' => '', 'consent_status' => 'accepted'));
check('no referrer on the home page: 直接访问', ($a['source_label'] ?? '') === $S::DIRECT_HOME && ($a['source_platform'] ?? '') === 'direct_or_unknown');
$a = submit($inner, array('landing_ad_url' => $inner, 'referrer' => 'android-app://com.whatsapp/', 'consent_status' => 'rejected'));
check('the entry page opened from WhatsApp on Android: 聊天（WhatsApp）, referrer kept', ($a['source_label'] ?? '') === '聊天（WhatsApp）' && ($a['referrer'] ?? '') === 'android-app://com.whatsapp/' && ($a['source_platform'] ?? '') === 'chat');
$a = submit($home, array('landing_ad_url' => $home, 'referrer' => '', 'consent_status' => 'accepted'), '', array('landing' => $inner, 'ref' => 'android-app://com.google.android.gm/', 'at' => microtime(true) * 1000 - 60000));
check('consented history whose first page came from Gmail: 邮件（Gmail）', ($a['source_label'] ?? '') === '邮件（Gmail）' && ($a['first_touch_scope'] ?? '') === 'consented_history');
$prev = 'https://fixture.example.invalid/products/';
$a = submit($inner, array('landing_ad_url' => $inner, 'referrer' => $prev, 'consent_status' => 'rejected', 'entry_referrer' => 'android-app://com.whatsapp/'));
check('a carried Android app entry is used', ($a['source_label'] ?? '') === '聊天（WhatsApp）' && ($a['first_touch_scope'] ?? '') === 'carried_entry_source' && ($a['previous_page'] ?? '') === $prev);
$a = submit($inner, array('landing_ad_url' => $inner, 'referrer' => $prev, 'consent_status' => 'rejected'), $fb);
check('the internal-unknown label inside the Facebook app becomes Facebook 社媒', ($a['source_label'] ?? '') === 'Facebook 社媒（付费/自然未确定）' && ($a['in_app'] ?? '') === 'Facebook');

// 5. Where the no-consent chain broke.
$reasons = array('expired', 'reload', 'back_forward', 'no_marker', 'broken');
$bad = array();
foreach ($reasons as $why) { $a = submit($inner, array('landing_ad_url' => $inner, 'referrer' => $prev, 'consent_status' => 'rejected', 'chain' => array('reason' => $why, 'age_min' => 135)));
 if (($a['source_label'] ?? '') !== $A::INTERNAL_UNKNOWN || ($a['chain_break'] ?? '') !== $why || ($why === 'expired') !== isset($a['chain_age_min'])) $bad[] = $why; }
check('each chain reason is stored on the internal-unknown label' . ($bad ? ': ' . implode(',', $bad) : ''), !$bad);
$a = submit($inner, array('landing_ad_url' => $inner, 'referrer' => $prev, 'consent_status' => 'rejected', 'chain' => array('reason' => '<script>', 'age_min' => 'x')));
check('an unknown reason is stored as unknown', ($a['chain_break'] ?? '') === 'unknown' && !isset($a['chain_age_min']));
$a = submit($inner, array('landing_ad_url' => $inner, 'referrer' => $prev, 'consent_status' => 'rejected', 'chain' => array('reason' => 'expired', 'age_min' => 99999999)));
check('the age is clamped', ($a['chain_age_min'] ?? null) === 100000);
$a = submit($inner, array('landing_ad_url' => $inner, 'referrer' => 'https://www.google.com/', 'consent_status' => 'rejected', 'chain' => array('reason' => 'reload')));
check('no chain reason on other labels', !isset($a['chain_break']));

// 6. 来源说明.
$n = function ($a) { return XI_Request_Attribution_V1::note($a); };
check('note: home direct', $n(array('source_label' => $S::DIRECT_HOME, 'landing_path' => '/', 'consent_status' => 'accepted')) === '这次访问的第一页是首页（/），浏览器没有提供来源网址');
check('note: inner direct', $n(array('source_label' => $S::DIRECT_INNER, 'landing_path' => '/fr/product/x/', 'consent_status' => 'accepted')) === '这次访问的第一页是内页（/fr/product/x/），浏览器没有提供来源网址');
check('note: Android app (named since beta.23)', $n(array('source_label' => '聊天（WhatsApp）', 'referrer' => 'android-app://com.whatsapp/')) === '从安卓 App 打开（WhatsApp）');
check('note: in-app browser', $n(array('source_label' => 'Facebook 社媒（付费/自然未确定）', 'in_app' => 'Facebook')) === '在 Facebook App 的内置浏览器里打开，没有来源网址');
check('note: carried entry', $n(array('source_label' => 'Google 自然搜索', 'first_touch_scope' => 'carried_entry_source', 'referrer' => 'https://www.google.com/', 'consent_status' => 'rejected')) === '访客拒绝 Cookie，来源由站内链接带过来：第一页来自 www.google.com'
 && $n(array('source_label' => $S::DIRECT_INNER, 'first_touch_scope' => 'carried_entry_source', 'referrer' => '', 'consent_status' => 'rejected')) === '访客拒绝 Cookie，来源由站内链接带过来：第一页是直接打开的');
check('note: chain expired with hours', $n(array('source_label' => $A::INTERNAL_UNKNOWN, 'consent_status' => 'rejected', 'chain_break' => 'expired', 'chain_age_min' => 135)) === '访客拒绝 Cookie，来源没带过来：上一页停留超过 2 小时（约 2.3 小时）');
check('note: chain reload / back / old page', $n(array('source_label' => $A::INTERNAL_UNKNOWN, 'consent_status' => 'rejected', 'chain_break' => 'reload')) === '访客拒绝 Cookie，来源没带过来：刷新了页面'
 && $n(array('source_label' => $A::INTERNAL_UNKNOWN, 'consent_status' => 'rejected', 'chain_break' => 'back_forward')) === '访客拒绝 Cookie，来源没带过来：用后退 / 前进键回到这一页'
 && $n(array('source_label' => $A::INTERNAL_UNKNOWN, 'consent_status' => 'unknown', 'chain_break' => 'unknown')) === '访客拒绝 Cookie，来源没带过来：原因未记录（页面是旧版脚本）');
check('note: nothing for ads or ordinary search', $n(array('source_label' => 'Google Ads')) === '' && $n(array('source_label' => 'Google 自然搜索', 'referrer' => 'https://www.google.com/')) === '');

// 7. Thank-you marker and carried entries.
$fragment = function ($a) { $f = XI_Conversions::carried_fragment(array('attribution' => $a)); if ($f === '') return null; parse_str(rawurldecode(substr($f, 4)), $q); return $q; };
$q = $fragment(array('consent_status' => 'rejected', 'landing_url' => $inner, 'referrer' => 'android-app://com.whatsapp/', 'source_label' => '聊天（WhatsApp）'));
check('the thank-you marker carries an Android app', is_array($q) && ($q['src'] ?? '') === 'android-app://com.whatsapp');
$q = $fragment(array('consent_status' => 'rejected', 'landing_url' => $inner, 'referrer' => '', 'source_label' => $S::DIRECT_HOME));
check('the thank-you marker carries direct for both new direct labels', is_array($q) && ($q['src'] ?? '') === 'direct' && is_array($fragment(array('consent_status' => 'rejected', 'landing_url' => $inner, 'referrer' => '', 'source_label' => $S::DIRECT_INNER))));
check('in-app labels without a referrer carry nothing', $fragment(array('consent_status' => 'rejected', 'landing_url' => $inner, 'referrer' => '', 'source_label' => 'Facebook 社媒（付费/自然未确定）', 'in_app' => 'Facebook')) === null);
check('carried_entry accepts an Android app, rejects a bad one', $A::carried_entry(array('entry_referrer' => 'android-app://com.whatsapp/')) === 'android-app://com.whatsapp/' && $A::carried_entry(array('entry_referrer' => 'android-app://bad/')) === null);
check('safe_ref keeps web referrers without query and Android apps only', $A::safe_ref('https://www.google.com/search?q=x') === 'https://www.google.com/search' && $A::safe_ref('android-app://com.whatsapp') === 'android-app://com.whatsapp/' && $A::safe_ref('javascript:alert(1)') === '');

echo $failures ? "$failures failure(s)\n" : "all passed\n";
exit($failures ? 1 : 0);
