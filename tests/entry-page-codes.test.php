<?php
// beta.23: a directly opened first page (home or not) rides along with the no-consent marker and decides 直接访问 vs 来源未提供;
// a submit address that keeps only the click id gets the same click's campaign codes from the page snapshot or the consented landing.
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
$site = 'https://fixture.example.invalid';
$home = $site . '/'; $inner = $site . '/fr/product/30hp-304-compact-tractor/'; $prev = $site . '/products/';
function submit($page, $request, $ua = '', $source = null) {
 $packet = array('_request' => $request); if ($source) $packet['_source'] = $source;
 return XI_Request_Attribution_V1::submission(array('xi_context' => json_encode($packet)), array('HTTP_REFERER' => $page, 'HTTP_USER_AGENT' => $ua));
}
$n = function ($a) { return XI_Request_Attribution_V1::note($a); };

// 1. Opened directly, then a later page: the carried first page decides.
$a = submit($inner, array('landing_ad_url' => $inner, 'referrer' => $prev, 'consent_status' => 'rejected', 'entry_referrer' => '', 'entry_page' => 'home'));
check('first page was the home page, sent from an inner page: 直接访问', ($a['source_label'] ?? '') === $S::DIRECT_HOME && ($a['entry_page'] ?? '') === 'home'
 && ($a['first_touch_scope'] ?? '') === 'carried_entry_source' && ($a['previous_page'] ?? '') === $prev && ($a['source_platform'] ?? '') === 'direct_or_unknown');
check('its note names the home page', $n($a) === '访客拒绝 Cookie，来源由站内链接带过来：第一页是直接打开的首页');
$a = submit($home, array('landing_ad_url' => $home, 'referrer' => $prev, 'consent_status' => 'rejected', 'entry_referrer' => '', 'entry_page' => 'inner'));
check('first page was an inner page, sent from the home page: 来源未提供', ($a['source_label'] ?? '') === $S::DIRECT_INNER && ($a['entry_page'] ?? '') === 'inner');
check('its note names an inner page', $n($a) === '访客拒绝 Cookie，来源由站内链接带过来：第一页是直接打开的内页');
$a = submit($inner, array('landing_ad_url' => $inner, 'referrer' => $prev, 'consent_status' => 'rejected', 'entry_referrer' => ''));
check('an older marker without the page: the submit page decides, as in beta.22', ($a['source_label'] ?? '') === $S::DIRECT_INNER && !isset($a['entry_page'])
 && $n($a) === '访客拒绝 Cookie，来源由站内链接带过来：第一页是直接打开的');
$bad = array();
foreach (array('x', 'HOME', '1', array('home'), 1, true) as $v) {
 $a = submit($inner, array('landing_ad_url' => $inner, 'referrer' => $prev, 'consent_status' => 'rejected', 'entry_referrer' => '', 'entry_page' => $v));
 if (($a['source_label'] ?? '') !== $S::DIRECT_INNER || isset($a['entry_page'])) $bad[] = json_encode($v);
}
check('anything other than home / inner is ignored' . ($bad ? ': ' . implode(',', $bad) : ''), !$bad);
$a = submit($inner, array('landing_ad_url' => $inner, 'referrer' => $prev, 'consent_status' => 'rejected', 'entry_referrer' => 'https://www.google.com/', 'entry_page' => 'home'));
check('a web source wins; the page flag only applies to opened-directly', ($a['source_label'] ?? '') === 'Google 自然搜索' && !isset($a['entry_page']));
$a = submit($inner, array('landing_ad_url' => $inner . '?campaign=sefk-x&device=m&loc=1001', 'referrer' => $prev, 'consent_status' => 'rejected', 'entry_referrer' => '', 'entry_page' => 'home'));
check('carried campaign codes still decide the label', ($a['source_label'] ?? '') === 'Google Ads' && ($a['campaign'] ?? '') === 'sefk-x');
$a = submit($inner, array('landing_ad_url' => $inner, 'referrer' => $prev, 'consent_status' => 'rejected', 'entry_referrer' => '', 'entry_page' => 'home'), 'Mozilla/5.0 (iPhone) Mobile/15E148 [FBAN/FBIOS;FBAV/470.0.0.0]');
check('an in-app browser still names its app', ($a['source_label'] ?? '') === 'Facebook 社媒（付费/自然未确定）' && ($a['in_app'] ?? '') === 'Facebook');
$a = submit($inner, array('landing_ad_url' => $inner, 'referrer' => $prev, 'consent_status' => 'accepted', 'entry_referrer' => '', 'entry_page' => 'home'));
check('with consent the marker is not used', ($a['source_label'] ?? '') === $A::INTERNAL_UNKNOWN && !isset($a['entry_page']));
check('carried_entry_page accepts home / inner only', $A::carried_entry_page(array('entry_page' => 'home')) === 'home' && $A::carried_entry_page(array('entry_page' => 'inner')) === 'inner'
 && $A::carried_entry_page(array('entry_page' => 'x')) === '' && $A::carried_entry_page(array()) === '' && $A::carried_entry_page(null) === '');

// 2. The thank-you marker passes the page flag on.
$fragment = function ($a) { $f = XI_Conversions::carried_fragment(array('attribution' => $a)); if ($f === '') return null; parse_str(rawurldecode(substr($f, 4)), $q); return $q; };
$q = $fragment(array('consent_status' => 'rejected', 'landing_url' => $inner, 'referrer' => '', 'source_label' => $S::DIRECT_HOME));
check('thank-you marker: home page = src=direct&h=1', is_array($q) && ($q['src'] ?? '') === 'direct' && ($q['h'] ?? '') === '1');
$q = $fragment(array('consent_status' => 'rejected', 'landing_url' => $inner, 'referrer' => '', 'source_label' => $S::DIRECT_INNER));
check('thank-you marker: inner page = src=direct&h=0', is_array($q) && ($q['src'] ?? '') === 'direct' && ($q['h'] ?? '') === '0');
$q = $fragment(array('consent_status' => 'rejected', 'landing_url' => $inner, 'referrer' => '', 'source_label' => $S::DIRECT_LEGACY));
check('thank-you marker: the old combined label has no h', is_array($q) && ($q['src'] ?? '') === 'direct' && !isset($q['h']));
$q = $fragment(array('consent_status' => 'rejected', 'landing_url' => $inner, 'referrer' => 'https://www.google.com/', 'source_label' => 'Google 自然搜索'));
check('thank-you marker: a web source has no h', is_array($q) && ($q['src'] ?? '') === 'https://www.google.com' && !isset($q['h']));

// 3. Campaign codes of the same click (the submit address keeps only the click id).
$sub = $site . '/it/products/1-5ton-electric-forklift/?gbraid=B1&gclid=G1';
$snap = $site . '/it/products/1-5ton-electric-forklift/?campaign=pmfk-el-eu&campaignid=123&device=m&loc=1008463&gad_source=1&gbraid=B1&gclid=G1';
$base = $A::parse($sub, '', 'accepted', 'server_submit_referrer');
check('fixture: the submit address alone has no campaign', ($base['campaign'] ?? '') === '' && ($base['source_label'] ?? '') === 'Google Ads');
$f = $A::with_codes($base, $snap, 'accepted', array());
check('page snapshot of the same click fills the campaign codes', ($f['campaign'] ?? '') === 'pmfk-el-eu' && ($f['campaign_id'] ?? '') === '123' && ($f['device'] ?? '') === 'm'
 && ($f['loc'] ?? '') === '1008463' && ($f['codes_from'] ?? '') === 'page_snapshot');
check('label, basis, consent and click ids stay', ($f['source_label'] ?? '') === 'Google Ads' && ($f['capture_basis'] ?? '') === 'server_submit_referrer'
 && ($f['consent_status'] ?? '') === 'accepted' && ($f['gclid'] ?? '') === 'G1' && ($f['gbraid'] ?? '') === 'B1' && ($f['landing_path'] ?? '') === '/it/products/1-5ton-electric-forklift/');
check('the inquiry centre field A1 now matches', $A::legacy($f)['A1'] === 'pmfk-el-eu');
check('other fields of the record are kept', ($A::with_codes(array_merge($base, array('previous_page' => $prev, 'chain_break' => 'reload')), $snap, 'accepted', array())['previous_page'] ?? '') === $prev);
$other = $A::with_codes($base, str_replace('gclid=G1', 'gclid=G2', $snap), 'accepted', array());
check('a different click id: nothing is added', ($other['campaign'] ?? '') === '' && !isset($other['codes_from']));
$none = $A::with_codes($base, $site . '/it/products/1-5ton-electric-forklift/?campaign=pmfk-el-eu&device=m&loc=1008463', 'accepted', array());
check('no shared click id: nothing is added', ($none['campaign'] ?? '') === '' && !isset($none['codes_from']));
$tagged = $A::parse($site . '/x/?campaign=sefk-a&gclid=G1', '', 'accepted', 'server_submit_referrer');
check('an address that has a campaign keeps it', ($A::with_codes($tagged, $site . '/x/?campaign=sefk-b&gclid=G1', 'accepted', array())['campaign'] ?? '') === 'sefk-a');
$history = array('landing' => $site . '/it/product-category/electric-forklift/?campaign=pmfk-el-eu&device=m&loc=1008463&gbraid=B1&gclid=G1', 'ref' => '', 'at' => microtime(true) * 1000 - 3600000);
$h = $A::with_codes($base, $sub, 'accepted', $history);
check('consented landing of the same click fills the codes', ($h['campaign'] ?? '') === 'pmfk-el-eu' && ($h['codes_from'] ?? '') === 'consented_landing' && ($h['landing_path'] ?? '') === '/it/products/1-5ton-electric-forklift/');
check('no consent: the stored landing is not used', ($A::with_codes($base, $sub, 'rejected', $history)['campaign'] ?? '') === '');
check('an expired landing is not used', ($A::with_codes($base, $sub, 'accepted', array_merge($history, array('at' => microtime(true) * 1000 - 31 * DAY_IN_SECONDS * 1000)))['campaign'] ?? '') === '');
check('a landing of another click is not used', ($A::with_codes($base, $sub, 'accepted', array_merge($history, array('landing' => str_replace('gclid=G1', 'gclid=G9', $history['landing']))))['campaign'] ?? '') === '');
check('an outside address is never used', ($A::with_codes($base, 'https://evil.example/x/?campaign=a&gclid=G1&gbraid=B1', 'accepted', array())['campaign'] ?? '') === '');
check('nothing to fill: unchanged', $A::with_codes(array(), $snap, 'accepted', array()) === array() && $A::with_codes($base, '', 'unknown', null) === $base);
// Through submission(): the client snapshot path still works and the thank-you marker carries the filled code, never the click id.
$a = submit($sub, array('landing_ad_url' => $snap, 'referrer' => $prev, 'consent_status' => 'rejected'));
check('submission: same page, snapshot codes are used', ($a['campaign'] ?? '') === 'pmfk-el-eu' && ($a['source_label'] ?? '') === 'Google Ads');
$q = $fragment($A::with_codes($A::parse($sub, '', 'rejected', 'server_submit_referrer'), $snap, 'rejected', array()));
check('thank-you marker of a filled record carries the campaign but no click id', is_array($q) && ($q['campaign'] ?? '') === 'pmfk-el-eu' && !isset($q['gclid']) && !isset($q['gbraid']));

// 4. Notes: none on ad inquiries; apps by name. Social profile links.
$gapp = 'android-app://com.google.android.googlequicksearchbox/';
check('no note on a Google Ads inquiry clicked in the Google app', $n(array('source_label' => 'Google Ads', 'referrer' => $gapp, 'consent_status' => 'accepted')) === '');
check('no note on other ad labels', $n(array('source_label' => 'Facebook 广告', 'referrer' => 'android-app://com.facebook.katana/')) === '' && $n(array('source_label' => 'Microsoft Ads', 'referrer' => $gapp)) === ''
 && $n(array('source_label' => '付费广告（平台未知）', 'referrer' => $gapp)) === '' && $n(array('source_label' => 'Google Ads（历史营销记录）', 'referrer' => $gapp)) === '');
check('the Google app is named 谷歌', $n(array('source_label' => 'Google 自然搜索', 'referrer' => $gapp)) === '从安卓 App 打开（谷歌）');
check('known apps by name, unknown by package', $n(array('source_label' => '聊天（WhatsApp）', 'referrer' => 'android-app://com.whatsapp/')) === '从安卓 App 打开（WhatsApp）'
 && $n(array('source_label' => '其他 App：com.example.catalog', 'referrer' => 'android-app://com.example.catalog/')) === '从安卓 App 打开（com.example.catalog）');
check('carried app entry by name', $n(array('source_label' => '邮件（Gmail）', 'first_touch_scope' => 'carried_entry_source', 'referrer' => 'android-app://com.google.android.gm/', 'consent_status' => 'rejected'))
 === '访客拒绝 Cookie，来源由站内链接带过来：第一页从安卓 App 打开（Gmail）');
check('direct and internal notes are unchanged', $n(array('source_label' => $S::DIRECT_HOME, 'landing_path' => '/', 'consent_status' => 'accepted')) === '这次访问的第一页是首页（/），浏览器没有提供来源网址');
$lab = function ($landing, $ref = '') { return XI_Inquiry_Source_V1::label(array('R4' => $landing, 'R3' => $ref)); };
check('Facebook page link (utm_medium=bio): 社媒（主页链接）', $lab($home . '?utm_source=fb&utm_medium=bio&utm_campaign=fb_01', 'https://facebook.com/') === 'Facebook 社媒（主页链接）'
 && $lab($home . '?utm_source=instagram&utm_medium=link_in_bio') === 'Instagram 社媒（主页链接）' && $lab($home . '?utm_source=tiktok&utm_medium=profile') === 'TikTok 社媒（主页链接）');
check('other social links keep their labels', $lab($home . '?utm_source=fb&utm_campaign=fb_01', 'https://facebook.com/') === 'Facebook 社媒（付费/自然未确定）'
 && $lab($home . '?utm_source=fb&utm_medium=cpc') === 'Facebook 广告' && $lab($home, 'https://www.facebook.com/') === 'Facebook 社媒（付费/自然未确定）');
check('a profile link still maps to the FB channel', strpos('Facebook 社媒（主页链接）', 'Facebook') === 0 && $A::platform_of('Facebook 社媒（主页链接）') === 'meta_unspecified');

echo $failures ? "$failures failure(s)\n" : "all passed\n";
exit($failures ? 1 : 0);
