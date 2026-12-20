<?php
namespace Tests;
final class ImageRenderer
{
    public static function render(string $markup,array $values=[]): string
    {
        $props=[];preg_match_all('/(:?[\w-]+)(?:="([^"]*)")?/',$markup,$matches,PREG_SET_ORDER);
        foreach($matches as $m){$key=$m[1];if(in_array($key,['x-spa-image']))continue;$dynamic=str_starts_with($key,':');$value=$m[2]??true;if($dynamic)$value=$values[ltrim($value,'$')]??null;$props[ltrim($key,':')]=$value;}
        ob_start();component('spa-image',$props);return ob_get_clean();
    }
}
