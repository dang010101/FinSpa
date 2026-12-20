<?php
namespace App\Support;

final class Validator
{
    public static function validate(array $input, array $rules): array
    {
        $out=[];$errors=[];
        foreach($rules as $field=>$spec) {
            $items=is_array($spec)?$spec:explode('|',$spec);
            if(in_array('sometimes',$items,true)&&!array_key_exists($field,$input))continue;
            $v=$input[$field]??null;
            $nullable=in_array('nullable',$items,true);
            if(($v===null || $v==='') && $nullable) { if(array_key_exists($field,$input))$out[$field]=null; continue; }
            foreach($items as $rule) {
                [$name,$args]=array_pad(explode(':',$rule,2),2,'');
                $missing=$v===null || $v==='' || (is_array($v)&&!$v);
                $valid=match($name) {
                    'sometimes'=>true,
                    'required'=>!$missing,
                    'nullable'=>true,
                    'string'=>is_string($v),
                    'integer'=>is_int($v)||(is_string($v)&&preg_match('/^-?\d+$/D',$v)&&filter_var($v,FILTER_VALIDATE_INT)!==false),
                    'boolean'=>in_array($v,[true,false,0,1,'0','1'],true),
                    'accepted'=>in_array($v,[true,1,'1','yes','on','true'],true),
                    'min'=>in_array('integer',$items,true)?is_scalar($v)&&(int)$v>=(int)$args:is_string($v)&&mb_strlen($v)>=(int)$args,
                    'max'=>in_array('integer',$items,true)?is_scalar($v)&&(int)$v<=(int)$args:is_string($v)&&mb_strlen($v)<=(int)$args,
                    'email'=>is_string($v)&&filter_var($v,FILTER_VALIDATE_EMAIL)!==false,
                    'in'=>is_scalar($v)&&in_array((string)$v,explode(',',$args),true),
                    'regex'=>is_string($v)&&preg_match($args,$v)===1,
                    'uuid'=>is_string($v)&&preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD',$v),
                    'date'=>self::date($v),
                    'date_format'=>self::format($v,$args),
                    'exists'=>self::exists($v,$args),
                    'letters_digits'=>is_string($v)&&preg_match('/[a-zA-Z]/',$v)&&preg_match('/[0-9]/',$v),
                    'password_size'=>is_string($v)&&strlen($v)<=72&&!str_contains($v,"\0"),
                    'confirmed'=>is_string($v)&&$v===($input[$field.'_confirmation']??null),
                    'different'=>$v!==($input[$args]??null),
                    default=>throw new \LogicException('Quy tắc nhập liệu chưa được định nghĩa: '.$name),
                };
                if(!$valid){$errors[$field][]='Thông tin '.$field.' không hợp lệ ('.$name.').';break;}
            }
            if(!isset($errors[$field]) && array_key_exists($field,$input))$out[$field]=in_array('integer',$items,true)?(int)$v:(in_array('boolean',$items,true)?(int)$v:$v);
        }
        if($errors)throw new HttpException(422,'Vui lòng kiểm tra lại thông tin nhập.',$errors);
        return $out;
    }
    public static function format(mixed $value,string $format): bool
    {
        if(!is_string($value))return false;
        $d=\DateTimeImmutable::createFromFormat('!'.$format,$value,new \DateTimeZone('Asia/Ho_Chi_Minh'));
        return $d && $d->format($format)===$value;
    }
    private static function date(mixed $v): bool
    {
        if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}(?::\d{2})?)?$/D',$v))return false;
        try{$d=new \DateTimeImmutable($v);return $d->format('Y-m-d')===substr($v,0,10);}catch(\Throwable){return false;}
    }
    private static function exists(mixed $v,string $args): bool
    {
        if(!is_scalar($v))return false; [$t,$c]=explode(',',$args);
        return Database::scalar('SELECT 1 FROM '.Database::identifier($t).' WHERE '.Database::identifier($t,$c).'=? LIMIT 1',[$v])!==null;
    }
    public static function password(string $v): void
    {
        self::validate(['password'=>$v],['password'=>'required|string|min:10|password_size|letters_digits']);
    }
}
