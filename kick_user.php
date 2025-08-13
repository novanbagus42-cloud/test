<?php
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['id'])){
  require_once 'config.php';
  try{
    $API = connectRouter($router);
    $API->comm('/ppp/active/remove',['.id'=>$_POST['id']]);
    $API->disconnect();
  }catch(Exception $e){/* log error */}
  header('Location: dashboard.php');
  exit;
}
?>
