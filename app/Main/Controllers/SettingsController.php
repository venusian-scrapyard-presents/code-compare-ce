<?php

namespace App\Main\Controllers;

use ReflectionException;
use Surface\Toolkits\View;

class SettingsController
{
    /**
     * The app's settings, in a window of their own.
     *
     * @throws ReflectionException
     */
    public function index(): void
    {
        View::render('views.settings.index', []);
    }
}
