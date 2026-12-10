<?php
namespace App\Controllers;

use App\Core\Controller;

class ClassroomController extends Controller {
    public function index(): void {
        $this->view('classrooms.php');
    }
}
