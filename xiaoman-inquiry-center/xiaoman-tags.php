<?php
/** Read-only Xiaoman customer tags for synced inquiries (beta.24, user 2026-12-01: "小满标签拉回询盘中心").
 * Background job: inquiry -> its Xiaoman lead (stored lead_id) -> the customer it became -> that customer's tag names.
 * Only tag names and a state are stored per inquiry; never contacts, remarks or any other customer data. Nothing is written to Xiaoman. */
if (!defined('ABSPATH')) return;
final class XI_Xiaoman_Tags_V1 {
 const TICK='xi_tags_tick_v1';
 const GROUP='xiaoman-xiaoman';
 const INDEX='xi_tags_due_v1';       // inquiry id => next check (unix time)
 const CURSOR='xi_tags_cursor_v1';   // highest inquiry id already added to the index
 const LOCK='xi_tags_lock_v1';
 const LAST='xi_tags_last_v1';
 const PAUSE='xi_tags_pause_v1';     // after a rate limit: lead pushes share this Xiaoman client and come first
 const OFFSETS=array(1,3,7,14,30);   // days after submission: sales usually tag within days
 const BACKFILL_DAYS=90;
 const BATCH=10;                     // per site and run: six sites share one Xiaoman client
 const BUDGET=20;                    // seconds per background run
 const ENDPOINTS=array('/v1/lead/info','/v1/company/info');
 static $now=null;                   // tests only
 static function now(){return self::$now!==null?self::$now:time();}
 static function key($id){return XI_QUEUE_PREFIX.'tags_v1_'.absint($id);}
 static function row($id){$r=get_option(self::key($id),array());return is_array($r)?$r:array();}
 static function enabled(){
  return XI_Native_Xiaoman_Sync::crm_enabled()&&XI_Config::credential('id')!==''&&XI_Config::credential('secret')!==''&&apply_filters('xi_xiaoman_tags_enabled',true);
 }
 static function boot(){
  add_action('init',array(__CLASS__,'setup'),26);
  add_action(self::TICK,array(__CLASS__,'tick'));
  add_action('admin_post_xi_tags_refresh',array(__CLASS__,'refresh_action'));
 }
 static function setup(){
  // Only where background work runs: no extra queries on visitors' page views.
  if(!is_admin()&&!(function_exists('wp_doing_cron')&&wp_doing_cron())&&!(defined('WP_CLI')&&WP_CLI))return;
  if(!function_exists('as_has_scheduled_action'))return;
  $on=self::enabled();$has=as_has_scheduled_action(self::TICK,array(),self::GROUP);
  if($on&&!$has)as_schedule_recurring_action(time()+120,300,self::TICK,array(),self::GROUP,true);
  if(!$on&&$has)as_unschedule_all_actions(self::TICK,array(),self::GROUP);
 }
 static function stop(){if(function_exists('as_unschedule_all_actions'))as_unschedule_all_actions(self::TICK,array(),self::GROUP);}
 // The next planned check after $now for an inquiry submitted at $submitted; 0 = no more checks.
 static function next_after($submitted,$now){
  foreach(self::OFFSETS as $d){$t=$submitted+$d*DAY_IN_SECONDS;if($t>$now)return $t;}
  return 0;
 }
 static function index(){$i=get_option(self::INDEX,array());return is_array($i)?$i:array();}
 // New inquiries enter the plan one day after submission; on the first run, the last 90 days are planned for now.
 static function discover(){
  global $wpdb;$t=XI_Native_Inquiry_Center::table();$now=self::now();$from=$now-self::BACKFILL_DAYS*DAY_IN_SECONDS;
  $cursor=get_option(self::CURSOR,null);
  if($cursor===null){
   $first=$wpdb->get_var($wpdb->prepare('SELECT MIN(id) FROM '.$t.' WHERE created_at>=%s AND '.XI_Native_Inquiry_Center::base_where(),gmdate('Y-m-d H:i:s',$from)));
   $cursor=$first?(int)$first-1:(int)$wpdb->get_var('SELECT MAX(id) FROM '.$t);
  }
  $rows=$wpdb->get_results($wpdb->prepare('SELECT id, created_at FROM '.$t.' WHERE id>%d AND '.XI_Native_Inquiry_Center::base_where().' ORDER BY id ASC LIMIT 500',(int)$cursor),ARRAY_A);
  if(!$rows)return;
  $index=self::index();
  foreach($rows as $r){
   $id=(int)$r['id'];$cursor=$id;$s=strtotime($r['created_at'].' UTC');
   if(!$s||$s<$from)continue;
   $index[$id]=$s+DAY_IN_SECONDS<=$now?$now:$s+DAY_IN_SECONDS;
  }
  update_option(self::INDEX,$index,false);update_option(self::CURSOR,(int)$cursor,false);
 }
 static function tick(){
  if(!self::enabled()||!XI_Native_Inquiry_Center::exists())return;
  if((int)get_option(self::PAUSE,0)>self::now())return;
  if(!add_option(self::LOCK,time(),'',false)){if((int)get_option(self::LOCK,0)>time()-600)return;update_option(self::LOCK,time(),false);}
  try{
   self::discover();
   $index=self::index();asort($index);$now=self::now();$start=microtime(true);$done=0;
   foreach($index as $id=>$due){
    if($due>$now||$done>=self::BATCH||microtime(true)-$start>self::BUDGET)break;
    $done++;$next=self::check($id,$now);
    if($next===false)break;                       // auth / rate limit: stop this run, keep the plan
    if($next>0)$index[$id]=$next;else unset($index[$id]);
   }
   update_option(self::INDEX,$index,false);update_option(self::LAST,array('at'=>time(),'checked'=>$done,'planned'=>count($index)),false);
  }finally{delete_option(self::LOCK);}
 }
 // One inquiry: returns the next check time, 0 when done, or false when the run should stop (token or rate limit).
 static function check($id,$now){
  $id=absint($id);$saved=XI_Native_Inquiry_Center::row($id);
  if(!$saved)return 0;
  $record=XI_Native_Inquiry_Center::record($saved);
  if(!empty($record['import'])){self::save($id,array('state'=>'imported','tags'=>array(),'checked'=>$now));return 0;}
  $submitted=strtotime($saved['created_at'].' UTC');$next=self::next_after($submitted?:$now,$now);
  $sync=XI_Native_Xiaoman_Sync::row($id);$lead=(string)($sync['lead_id']??'');
  if(($sync['status']??'')!=='success'||!preg_match('/^[1-9][0-9]*$/D',$lead)){
   $waiting=in_array($sync['status']??'',array('queued','retry','authorizing','sending'),true);
   self::save($id,array('state'=>'no_lead','tags'=>array(),'checked'=>$now));
   return $waiting?$now+HOUR_IN_SECONDS:$next;
  }
  $row=self::row($id);$company=(string)($row['company']??'');
  if($company===''){
   $lead_info=self::get('/v1/lead/info',array('lead_id'=>$lead));
   if(is_wp_error($lead_info))return self::failed($id,$lead_info,$now,$next);
   $company=is_scalar($lead_info['company_id']??null)?(string)$lead_info['company_id']:'';
   if(!preg_match('/^[1-9][0-9]*$/D',$company)){self::save($id,array('state'=>'not_converted','tags'=>array(),'checked'=>$now,'errors'=>0));return $next;}
  }
  $info=self::get('/v1/company/info',array('company_id'=>$company));
  if(is_wp_error($info))return self::failed($id,$info,$now,$next);
  $tags=self::names($info['tag']??array());
  self::save($id,array('state'=>$tags?'tagged':'none','tags'=>$tags,'company'=>$company,'checked'=>$now,'errors'=>0));
  return $next;
 }
 // Tag names only (Xiaoman returns tag_id, tag_name, tag_color, user info ...).
 static function names($list){
  $out=array();
  foreach(is_array($list)?$list:array() as $t){$n=is_array($t)&&is_scalar($t['tag_name']??null)?trim(sanitize_text_field((string)$t['tag_name'])):'';if($n!=='')$out[]=mb_substr($n,0,40);}
  return array_slice(array_values(array_unique($out)),0,20);
 }
 static function failed($id,$error,$now,$next){
  $row=self::row($id);$n=(int)($row['errors']??0)+1;
  self::save($id,array('error'=>mb_substr($error->get_error_message(),0,120),'error_at'=>$now,'errors'=>$n));
  if($error->get_error_code()==='limit')update_option(self::PAUSE,$now+HOUR_IN_SECONDS,false);
  if(in_array($error->get_error_code(),array('auth','limit'),true))return false;
  $retry=$now+2*HOUR_IN_SECONDS;
  if($n>=3)return $next;                          // give this check up; the next planned one may work
  return $next>0&&$next<$retry?$next:$retry;
 }
 static function save($id,$values){
  $row=array_merge(self::row($id),$values);
  if(($values['errors']??null)===0)unset($row['error'],$row['error_at']);
  update_option(self::key($id),$row,false);
 }
 static function get($path,$query){
  if(!in_array($path,self::ENDPOINTS,true))return new WP_Error('endpoint','只读端点无效');
  $token=XI_Xiaoman_Queue_V1::token();
  if(is_wp_error($token))return new WP_Error('auth',$token->get_error_message());
  $r=wp_remote_get(XI_Xiaoman_Queue_V1::API.$path.'?'.http_build_query($query,'','&'),array('timeout'=>20,'redirection'=>0,
   'headers'=>array('Accept'=>'application/json','Authorization'=>$token)));
  if(is_wp_error($r))return new WP_Error('network','读取小满时网络异常');
  $http=(int)wp_remote_retrieve_response_code($r);$d=json_decode(wp_remote_retrieve_body($r),true);
  $code=is_array($d)&&is_numeric($d['code']??null)?(int)$d['code']:0;
  if($http===401||$code===401){delete_transient(XI_Xiaoman_Queue_V1::TOKEN);return new WP_Error('auth','小满令牌失效，下次再试');}
  // A token cached before beta.24 may carry the lead scope only: drop it so the next one asks for company + lead.
  if($http===403||$code===403){delete_transient(XI_Xiaoman_Queue_V1::TOKEN);return new WP_Error('auth','小满接口没有读取客户的权限');}
  if($http===429||$code===429)return new WP_Error('limit','小满接口限流，下次再试');
  if($http!==200||$code!==200||!is_array($d['data']??null))return new WP_Error('api','读取失败（HTTP '.$http.' / API '.$code.'）');
  return $d['data'];
 }
 // What the inquiry list shows.
 static function label($id){
  $row=self::row($id);$state=(string)($row['state']??'');
  if($state==='tagged')return '小满标签：'.implode('、',(array)$row['tags']);
  $text=array('none'=>'小满标签：无','not_converted'=>'小满：未转客户','no_lead'=>'小满：未进小满','imported'=>'')[$state]??'';
  if($text===''&&$state===''){$i=self::index();if(isset($i[(int)$id]))$text='小满标签：待查';}
  return $text;
 }
 static function checked_text($id){
  $row=self::row($id);if(empty($row['checked']))return '还没核对';
  $t=wp_date('Y-m-d H:i',(int)$row['checked']);
  return '核对于 '.$t.(!empty($row['error'])?'（上次读取失败：'.$row['error'].'）':'');
 }
 static function refresh_action(){
  if(!current_user_can('manage_options'))wp_die('没有权限',403);
  $id=absint($_POST['id']??0);check_admin_referer('xi_tags_refresh_'.$id);
  if($id&&self::enabled()){
   $now=time();$next=self::check($id,$now);$index=self::index();
   if($next===false){/* token or rate limit: keep the plan as it was */}
   elseif($next>0)$index[$id]=$next;else unset($index[$id]);
   update_option(self::INDEX,$index,false);
  }
  wp_safe_redirect(XI_Native_Inquiry_Center::url(array('inquiry'=>$id)));exit;
 }
 // Tag names and states with counts, for the filter list.
 static function counts(){
  global $wpdb;$out=array();
  $rows=$wpdb->get_col($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE %s",$wpdb->esc_like(XI_QUEUE_PREFIX.'tags_v1_').'%'));
  foreach((array)$rows as $raw){
   $r=maybe_unserialize($raw);if(!is_array($r))continue;
   if(($r['state']??'')==='tagged')foreach((array)($r['tags']??array()) as $n)$out[$n]=($out[$n]??0)+1;
   elseif(($r['state']??'')==='not_converted')$out['未转客户']=($out['未转客户']??0)+1;
   elseif(($r['state']??'')==='none')$out['无标签']=($out['无标签']??0)+1;
  }
  arsort($out);return $out;
 }
 // SQL for the dashboard filter: any of the ticked tags (or 未转客户 / 无标签).
 static function clause($tags,$table){
  global $wpdb;$or=array();
  foreach((array)$tags as $t){
   if($t==='未转客户')$or[]=$wpdb->prepare('xi_tag.option_value LIKE %s','%'.$wpdb->esc_like('s:5:"state";s:13:"not_converted";').'%');
   elseif($t==='无标签')$or[]=$wpdb->prepare('xi_tag.option_value LIKE %s','%'.$wpdb->esc_like('s:5:"state";s:4:"none";').'%');
   else $or[]=$wpdb->prepare('xi_tag.option_value LIKE %s','%'.$wpdb->esc_like(':"'.$t.'";').'%');
  }
  if(!$or)return '';
  return " AND EXISTS (SELECT 1 FROM {$wpdb->options} xi_tag WHERE xi_tag.option_name=CONCAT('".esc_sql(XI_QUEUE_PREFIX.'tags_v1_')."', $table.id) AND (".implode(' OR ',$or).'))';
 }
}
add_action('plugins_loaded',array('XI_Xiaoman_Tags_V1','boot'),23);
