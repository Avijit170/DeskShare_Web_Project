<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;

class AuthController extends Controller {
    public function login(): void {
        $this->view('auth/login.php');
    }

    public function signup(): void {
        $this->view('auth/signup.php');
    }

    public function logout(): void {
        Auth::logout();
        header('Location: ' . BASE_URL . '/index.php');
        exit;
    }
}
