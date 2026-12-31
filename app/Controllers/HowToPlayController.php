<?php

/**
 * app/Controllers/HowToPlayController.php
 *
 * Public how-to-play / rules reference page.
 * No authentication required — accessible to guests and registered users alike.
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\SessionHelper;

class HowToPlayController extends BaseController
{
    public function index(array $params = []): void
    {
        $this->render('how_to_play', [
            'title'         => 'How to Play',
            'currentUserId' => SessionHelper::userId(),
        ], 'main');
    }
}
