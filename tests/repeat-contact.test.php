<?php
// beta.23 (user, 2026-12-01: "只记一次"): the same person (e-mail or phone) whose earlier inquiry on this site already sent a
// Google Ads conversion within 24 hours is not sent to Google Ads again. In-memory SQLite only; no WordPress or network.
define('ABSPATH', __DIR__ . '/wp-interface-fixture/'); define('ARRAY_A', 'ARRAY_A'); define('XI_HOST', 'fixture.example.invalid');
class WP_Error { function __construct(public $code, public $message) {} }
function wp_parse_args($v, $defaults) { return array_merge($defaults, $v); }
function get_option($key, $default = null) { return $key === 'xi_conversion_config_v1' ? $GLOBALS['cfg'] : ($GLOBALS['options'][$key] ?? $default); }
function update_option($key, $value, $autoload = null) { $GLOBALS['options'][$key] = $value; return true; }
function delete_option($key) { unset($GLOBALS['options'][$key]); return true; }
function absint($v) { return abs((int) $v); }
function post_type_exists($type) { return $type === 'rcb-cookie'; }
function get_posts($args) { return array((object) array('ID' => 1, 'post_status' => 'publish')); }
function get_post_meta($id, $key, $single) { return array('analytics_storage', 'ad_storage', 'ad_user_data'); }
function wp_timezone_string() { return 'Asia/Shanghai'; }
function wp_json_encode($v) { return json_encode($v); }
function is_email($v) { return filter_var($v, FILTER_VALIDATE_EMAIL) !== false; }
class XI_Native_Inquiry_Trash { static function has($id) { return false; } }
class XI_Native_Inquiry_Center {
 static function number($id) { return 'FW-N' . $id; }
 static function row($id) { return isset($GLOBALS['subs'][(int) $id]) ? array('id' => (int) $id) : null; }
 static function record($row) { return $GLOBALS['subs'][(int) ($row['id'] ?? 0)] ?? array(); }
}
class FixtureWpdb {
 public $prefix = 'fixture_'; public PDO $db;
 function __construct() { $this->db = new PDO('sqlite::memory:'); $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); }
 function prepare($sql, ...$args) { $i = 0; return preg_replace_callback('/%[sd]/', function ($m) use (&$i, $args) { $v = $args[$i++]; return $m[0] === '%d' ? (string) (int) $v : $this->db->quote((string) $v); }, $sql); }
 function query($sql) { return $this->db->exec($sql); }
 function get_row($sql, $mode) { $r = $this->db->query($sql)->fetch(PDO::FETCH_ASSOC); return $r ?: null; }
 function get_col($sql) { return $this->db->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
 function get_var($sql) { $r = $this->db->query($sql)->fetch(PDO::FETCH_NUM); return $r ? $r[0] : null; }
 function insert($table, $data) { $cols = implode(',', array_keys($data)); $vals = implode(',', array_map(function ($v) { return $this->db->quote((string) $v); }, $data)); return $this->db->exec("INSERT INTO $table($cols) VALUES($vals)"); }
}
require dirname(__DIR__) . '/xiaoman-inquiry-center/conversions.php';
$cfg = array_merge(XI_Conversions::defaults(), array('enabled' => true, 'site_host' => XI_HOST, 'cutover_id' => 0, 'ga4_id' => 'G-FIXTURE', 'ads_id' => 'AW-123', 'ads_label' => 'FORM',
 'analytics_service' => 'fixture-analytics', 'ads_service' => 'fixture-ads', 'user_data_service' => 'fixture-ec'));
$wpdb = new FixtureWpdb(); XI_Conversions::$owner_schema = true;
$wpdb->query("CREATE TABLE fixture_xi_conversion_receipts(id INTEGER PRIMARY KEY AUTOINCREMENT, submission_id INTEGER UNIQUE, token_hash TEXT UNIQUE, request_uuid TEXT, form_kind TEXT,
 created_utc TEXT, expires_utc TEXT, site_timezone TEXT, is_test INTEGER DEFAULT 0, consent_at_submit TEXT, ga4_state TEXT DEFAULT 'pending', ads_state TEXT DEFAULT 'pending',
 ga4_claimed_utc TEXT, ads_claimed_utc TEXT, ga4_claim_owner TEXT, ads_claim_owner TEXT, ga4_callback_utc TEXT, ads_callback_utc TEXT)");
$failures = 0;
function check($name, $ok) { global $failures; echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n"; if (!$ok) $failures++; }
$granted = array('analytics_storage' => 'granted', 'ad_storage' => 'granted', 'ad_user_data' => 'granted');
$tokens = array();
function inquiry($id, $email, $phone, $test = false) {
 global $tokens; $GLOBALS['subs'][$id] = array('uuid' => 'uuid-' . $id, 'values' => array('F5' => $email, 'F6' => $phone));
 $tokens[$id] = XI_Conversions::issue($id, array('uuid' => 'uuid-' . $id, 'kind' => 'quick', 'is_test' => $test, 'values' => array('F5' => $email, 'F6' => $phone),
  'measurement_consent' => array('analytics_storage' => 'granted', 'ad_storage' => 'granted', 'ad_user_data' => 'granted')));
 return state($id);
}
function state($id) { global $wpdb; return $wpdb->get_var("SELECT ads_state FROM fixture_xi_conversion_receipts WHERE submission_id=" . (int) $id); }
function sent($id, $hours_ago = 0) { global $wpdb; $wpdb->query("UPDATE fixture_xi_conversion_receipts SET ads_state='callback', created_utc='" . gmdate('Y-m-d H:i:s', time() - (int) ($hours_ago * 3600)) . "' WHERE submission_id=" . (int) $id); }

check('first inquiry of a person is pending', inquiry(10, 'buyer@example.com', '+57 300 123 4567') === 'pending');
sent(10, 2);
check('same e-mail within 24 h after a sent conversion: repeat', inquiry(11, 'Buyer@Example.com ', '+57 311 000 0000') === 'repeat');
check('same phone written another way: repeat', inquiry(12, 'other@example.com', '3001234567') === 'repeat');
check('Gmail dots are the same address', inquiry(20, 'john.smith@gmail.com', '') === 'pending' && (sent(20, 1) || true) && inquiry(21, 'johnsmith@gmail.com', '') === 'repeat');
check('another person is pending', inquiry(13, 'someone@example.net', '+1 415 555 0199') === 'pending');
$r = XI_Conversions::claim($tokens[11], 'FW-N11', 'ads', $granted, XI_Conversions::PROTOCOL);
check('a repeat is never claimed for Ads', $r === array('dispatch' => false, 'reason' => 'repeat_contact') && state(11) === 'repeat');
$g = XI_Conversions::claim($tokens[11], 'FW-N11', 'ga4', $granted, XI_Conversions::PROTOCOL);
check('GA4 is unchanged for a repeat', is_array($g) && ($g['dispatch'] ?? false) === true);
$row = XI_Conversions::receipt($tokens[11], 'FW-N11');
check('the form response mask says Ads is not pending', is_array($row) && ($row['ads_state'] === 'pending') === false && $row['ga4_state'] !== 'repeat');
check('an earlier inquiry that was never sent does not block', inquiry(30, 'p2@example.com', '') === 'pending' && inquiry(31, 'p2@example.com', '') === 'pending');
check('a sent one older than 24 hours does not block', inquiry(40, 'p3@example.com', '') === 'pending' && (sent(40, 25) || true) && inquiry(41, 'p3@example.com', '') === 'pending');
check('a sent one 23 hours ago still blocks', inquiry(42, 'p4@example.com', '') === 'pending' && (sent(42, 23) || true) && inquiry(43, 'p4@example.com', '') === 'repeat');
check('test inquiries are never marked', inquiry(50, 'buyer@example.com', '', true) === 'pending');
$wpdb->query("UPDATE fixture_xi_conversion_receipts SET ads_state='callback', is_test=1 WHERE submission_id=50");
check('a sent test inquiry does not block a real one', inquiry(51, 'tester@example.com', '') === 'pending' && ($wpdb->query("UPDATE fixture_xi_conversion_receipts SET is_test=1, ads_state='callback' WHERE submission_id=51") !== false) && inquiry(52, 'tester@example.com', '') === 'pending');
$claimed = inquiry(60, 'p5@example.com', '') === 'pending' && $wpdb->query("UPDATE fixture_xi_conversion_receipts SET ads_state='claimed' WHERE submission_id=60") !== false;
check('a claimed one (sending) blocks too', $claimed && inquiry(61, 'p5@example.com', '') === 'repeat');
$only = inquiry(62, 'p6@example.com', '') === 'pending' && $wpdb->query("UPDATE fixture_xi_conversion_receipts SET ads_state='repeat' WHERE submission_id=62") !== false;
check('a repeat does not block the next one by itself (only sent ones count)', $only && inquiry(63, 'p6@example.com', '') === 'pending');
check('contact keys: short phones and bad e-mails are ignored', XI_Conversions::contact_keys(array('F5' => 'not-an-email', 'F6' => '12345')) === array()
 && count(XI_Conversions::contact_keys(array('F5' => 'a@example.com', 'F6' => '+44 20 7946 0958'))) === 2);
check('only earlier inquiries count', inquiry(70, 'late@example.com', '') === 'pending' && (sent(70, 0) || true) && !XI_Conversions::repeat_contact(69, array('values' => array('F5' => 'late@example.com'))));
check('nothing personal is stored in the receipts table', strpos(json_encode($wpdb->db->query('SELECT * FROM fixture_xi_conversion_receipts')->fetchAll(PDO::FETCH_ASSOC)), 'example') === false);

echo $failures ? "$failures failure(s)\n" : "all passed\n";
exit($failures ? 1 : 0);
