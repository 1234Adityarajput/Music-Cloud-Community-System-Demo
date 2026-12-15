<?php
include_once 'db_connect.php';
if(isset($_GET['id'])){
	$id = (int)$_GET['id'];
	if (isset($conn) && db_is_ready($conn)) {
		$res = $conn->query("SELECT * FROM uploads where id = ".$id);
		if (db_is_result($res) && ($qry = $res->fetch_array())) {
			foreach($qry as $k => $v){
				if($k=='title')
					$k = 'mtitle';
				$$k = $v;
			}
		}
	}
}
include 'new_music.php';
?>
