<?php
namespace App\Controllers;

use App\Core\Controller;

class ProfileController extends Controller {
    public function show(): void {
        $this->view('profile.php');
    }
}
