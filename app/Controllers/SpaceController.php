<?php
namespace App\Controllers;

use App\Core\Controller;

class SpaceController extends Controller {
    public function index(): void {
        $this->view('spaces.php');
    }
}
