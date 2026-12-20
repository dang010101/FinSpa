<?php
namespace App\Support;
final class View
{
    public static function render(string $name,array $data=[]): string
    {
        foreach($data as &$value)if(is_array($value) && array_is_list($value))$value=new ViewList($value);
        unset($value);
        $level=ob_get_level();ob_start();
        try{partial($name,$data);return ob_get_clean();}
        catch(\Throwable $error){while(ob_get_level()>$level)ob_end_clean();throw $error;}
    }
}
