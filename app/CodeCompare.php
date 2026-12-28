<?php

namespace App;

use Surface\Core\Kernels\WindowedMVCApplication;

class CodeCompare extends WindowedMVCApplication
{
    /** Run after the framework's and Topside's own, in this order, before the window opens. */
    protected array $app_bootstrappers = [];
}
