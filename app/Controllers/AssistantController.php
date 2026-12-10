<?php
namespace App\Controllers;

use App\Core\Controller;

class AssistantController extends Controller {
    public function index(): void {
        $this->view('assistant.php');
    }
}
