<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

class StaffLayout extends Component
{
    public function __construct(
        public bool $fullWidth = false,
        public bool $compactChrome = false,
    ) {}

    /**
     * Get the view / contents that represents the component.
     */
    public function render(): View
    {
        return view('layouts.staff');
    }
}
