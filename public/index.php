<?php
require_once dirname(__DIR__).'/bootstrap.php';
use App\Support\{Auth,Request,Response,Router,HttpException,ErrorNavigation};
try {
    if(PHP_VERSION_ID<80400||PHP_VERSION_ID>=80500)throw new RuntimeException('Cần PHP 8.4.x.');
    if(parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)==='/up'){if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET')throw new HttpException(405,'Phương thức không hợp lệ.');header('Content-Type: application/json');echo '{"status":"ok"}';exit;}
    if(str_contains(strtolower($_SERVER['CONTENT_TYPE']??''),'application/json')){try{$_POST=json_decode(file_get_contents('php://input'),true,64,JSON_THROW_ON_ERROR);}catch(JsonException){throw new HttpException(422,'JSON không hợp lệ.');}if(!is_array($_POST))throw new HttpException(422,'JSON không hợp lệ.');}
    $normalize=static function(array $data)use(&$normalize):array{foreach($data as $k=>&$v){if(is_array($v))$v=$normalize($v);elseif(is_string($v)&&!in_array($k,['password','password_confirmation','current_password','mat_khau','webhook_api_key'],true))$v=trim($v);}return $data;};$_POST=$normalize($_POST);$_GET=$normalize($_GET);
    Auth::start();$r=request();
    $response=Router::dispatch($r);
    if(($_SERVER['REQUEST_METHOD']??'GET')==='GET')unset($_SESSION['_old'],$_SESSION['_errors'],$_SESSION['status']);
} catch(Throwable $error) {
    $status=$error instanceof HttpException?$error->status:($error instanceof PDOException?(in_array((int)($error->errorInfo[1]??0),[1205,1213])?409:(in_array((int)($error->errorInfo[1]??0),[1062,1451,1452,3819,1264,1406,1048,1364])?422:500)):500);
    $message=$status>=500?'Không thể xử lý yêu cầu lúc này. Vui lòng thử lại cùng thao tác hoặc liên hệ quản lý.':($error instanceof PDOException?($status===409?'Dữ liệu đang được xử lý đồng thời. Vui lòng thử lại cùng thao tác.':'Dữ liệu bị trùng hoặc không thỏa ràng buộc. Vui lòng kiểm tra lại.'):$error->getMessage());
    $errors=$error instanceof HttpException?$error->errors:[];
    if($status>=500){$dir=BASE_PATH.'/storage/logs';if(!is_dir($dir))mkdir($dir,0700,true);file_put_contents($dir.'/app.log',gmdate('c').' '.request_id().' '.get_class($error).' code='.$error->getCode().' at '.basename($error->getFile()).':'.$error->getLine().PHP_EOL,FILE_APPEND|LOCK_EX);}
    $r=request();
    if($r->expectsJson())$response=Response::json(null,$message,$errors,$status);
    elseif(($errors||$error instanceof PDOException)&&($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        $_SESSION['_errors']=$errors?:['form'=>[$message]];$_SESSION['_old']=array_diff_key($_POST,array_flip(['password','password_confirmation','current_password','mat_khau','webhook_api_key','_token']));
        [$returnUrl]=ErrorNavigation::target($r,$status,Auth::user());
        $response=Response::redirect($returnUrl);
    } else {
        [$returnUrl,$returnLabel]=ErrorNavigation::target($r,$status,Auth::user());
        $response=Response::view('errors.business',['code'=>$status,'message'=>$message,'returnUrl'=>$returnUrl,'returnLabel'=>$returnLabel],$status);
    }
}
header('X-Content-Type-Options: nosniff');header('Referrer-Policy: same-origin');header('X-Frame-Options: SAMEORIGIN');header('Cache-Control: no-store');$response->send();
