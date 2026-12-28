<?php

namespace App\Main\Controllers;

use App\Window\WindowLook;
use ReflectionException;
use Surface\Toolkits\View;

class HomeController
{
    public function __construct(private readonly WindowLook $look) {}

    /**
     * The workspace: the open tabs, of which the first shows home, where a comparison starts.
     *
     * @throws ReflectionException
     */
    public function index(): void
    {
        $this->look->follow();
        View::render('views.home.index', []);
    }
}
