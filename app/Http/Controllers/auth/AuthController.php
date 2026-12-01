<?php

namespace App\Http\Controllers\auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function login()
    {
        if (Auth::check()) {
            $user = Auth::user();
            if ($user && $user->isAdmin()) {
                return redirect()->route('admin.dashboard');
            }
            if ($user && $user->isEmployee()) {
                return redirect()->route('admin.table-order.index');
            }
            return redirect()->route('site.home');
        }

        return response()
            ->view("backend.login")
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }
    function dologin(Request $request){
        $request->validate([
            'phone' => 'required|string',
            'password' => 'required|string',
        ]);

        $rawInput = trim($request->phone);
        $noSpaceInput = str_replace(' ', '', $rawInput);
        $password = $request->password;

        // Thử tìm tài khoản theo Số điện thoại, Tên đăng nhập (username - hỗ trợ cả 'admin 1' và 'admin1') hoặc Email
        $user = \App\Models\User::where('phone', $rawInput)
            ->orWhere('username', $rawInput)
            ->orWhere('username', $noSpaceInput)
            ->orWhere('email', $rawInput)
            ->orWhere('email', $noSpaceInput);

        // Alias tiện dụng cho demo
        if (in_array(strtolower($rawInput), ['admin', 'admin 1', 'admin1'])) {
            $user->orWhere('username', 'admin1');
        } elseif (in_array(strtolower($rawInput), ['nhanvien', 'nhanvien 1', 'nhanvien1'])) {
            $user->orWhere('username', 'nhanvien1');
        }

        $user = $user->first();

        if (!$user) {
            return redirect()->route('admin.login')->with('error', 'Tài khoản không tồn tại trong hệ thống!')->withInput();
        }

        if (!Hash::check($password, $user->password)) {
            return redirect()->route('admin.login')->with('error', 'Mật khẩu không chính xác!')->withInput();
        }

        // CHẶN TUYỆT ĐỐI KHÁCH HÀNG / THÀNH VIÊN VÀO ADMIN
        if (!$user->isAdmin() && !$user->isEmployee()) {
            return redirect()->route('admin.login')->with('error', 'Tài khoản này là Khách hàng / Thành viên, không có quyền truy cập trang quản trị!')->withInput();
        }

        // Kiểm tra trạng thái tài khoản
        if ($user->status != 1) {
            return redirect()->route('admin.login')->with('error', 'Tài khoản của bạn đang bị khóa hoặc ngừng kích hoạt!')->withInput();
        }

        // Đăng nhập hợp lệ và tái tạo Session ID để chống tấn công Session Fixation
        Auth::login($user);
        $request->session()->regenerate();

        // Hỗ trợ redirect an toàn nếu có tham số điều hướng nội bộ
        $redirectUrl = $request->input('redirect');
        if ($redirectUrl && is_string($redirectUrl)) {
            if (str_starts_with($redirectUrl, '/admin') && !str_starts_with($redirectUrl, '//') && !str_contains($redirectUrl, '\\') && !str_contains($redirectUrl, ':')) {
                // Nếu là nhân viên mà URL đích đòi hỏi quyền Admin, bỏ qua để redirect về POS
                if (!$user->isEmployee() || str_starts_with($redirectUrl, '/admin/table-order') || str_starts_with($redirectUrl, '/admin/order') || str_starts_with($redirectUrl, '/admin/booking') || str_starts_with($redirectUrl, '/admin/notifications')) {
                    return redirect($redirectUrl);
                }
            }
        }

        // Điều hướng chính xác theo phân quyền:
        // Nhân viên vào màn hình POS gọi món tại bàn
        if ($user->isEmployee()) {
            return redirect()->route('admin.table-order.index');
        }

        return redirect()->route('admin.dashboard');
    }

    function logout(){
        Auth::logout();
        return redirect()->route('admin.login');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
