<?php
namespace App\Policies;
final class OperationsPolicy
{
    public function allows(?object $user,string $ability,?string $resource=null): bool
    {
        if(!$user||$user->trang_thai!=='active')return false;
        $all=\App\Support\RoleMatrix::ALL;$desk=\App\Support\RoleMatrix::DESK;
        $roles=match($ability){
            'booking.read','customer.read','card.read'=>$all,
            'booking.reception','card.request','customer.write','money','report'=>$desk,
            'booking.serve'=>['quan_ly','ky_thuat'],
            'booking.complete'=>$all,
            'catalog.write','manager'=>['quan_ly'],
            'catalog.read'=>match($resource){'nhan-vien'=>['quan_ly'],'dich-vu'=>$all,default=>$desk},
            default=>[],
        };
        return in_array($user->vai_tro,$roles,true);
    }
}
