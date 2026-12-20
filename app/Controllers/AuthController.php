<?php
namespace App\Controllers;
use App\Support\{Auth,Request,Response};
final class AuthController
{
    public function loginForm(Request $r): Response { return Auth::user()?Response::redirect(Auth::user()->buoc_doi_mat_khau?'/doi-mat-khau':'/admin'):Response::view('auth.login'); }
    public function login(Request $r): Response { Auth::login($r->string('ten_dang_nhap'),$r->string('password'),$r->ip());return Response::redirect(Auth::user()->buoc_doi_mat_khau?'/doi-mat-khau':'/admin'); }
    public function passwordForm(Request $r): Response { return Response::view('auth.change-password'); }
    public function passwordChange(Request $r): Response { Auth::change($_POST);return Response::redirect('/admin','Đã đổi mật khẩu. Các phiên đăng nhập cũ đã bị vô hiệu hóa.'); }
    public function logout(Request $r): Response { Auth::logout();return Response::redirect('/dang-nhap','Bạn đã đăng xuất.'); }
}
