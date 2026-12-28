<?php
// Minimal data for entry-test.php and meet-test.php. Throwaway site only: wp eval-file tests/seed.php
defined( 'WP_CLI' ) || exit; // Never runs from a web address.
global $wpdb; use SchoolSportsMeet\Database\Tables as T;
$now = gmdate('Y-m-d H:i:s');
$add = function($table,$row) use ($wpdb,$now) { if (!$wpdb->insert($table,$row+array('created_at'=>$now,'updated_at'=>$now))) die($wpdb->last_error); return $wpdb->insert_id; };
$ed = $add(T::editions(), array('title'=>'T','edition_year'=>2027,'status'=>'setup','is_current'=>1,'timezone'=>'Asia/Colombo'));
foreach (array('A'=>'Red','B'=>'Blue') as $c=>$n) $add(T::houses(), array('edition_id'=>$ed,'name'=>$n,'short_code'=>$c,'colour'=>'#111111'));
$type = $add(T::lookup('event_types'), array('edition_id'=>$ed,'name'=>'Track'));
$age = $add(T::lookup('age_groups'), array('edition_id'=>$ed,'name'=>'Under 13'));
$div = $add(T::lookup('divisions'), array('edition_id'=>$ed,'name'=>'Boys'));
$add(T::events(), array('edition_id'=>$ed,'code'=>'E1','name'=>'Sprint','event_type_id'=>$type,'age_group_id'=>$age,'division_id'=>$div,'status'=>'active'));
