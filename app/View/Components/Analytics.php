<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Models\Campaign;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class Analytics extends Component
{
    /**
     * @var Campaign
     */
    public $campaign;

    /**
     * @var mixed[]
     */
    public $checkout;

    /**
     * Create a new component instance.
     */
    public function __construct(Campaign $campaign, array $checkout = [])
    {
        $this->campaign = $campaign;
        $this->checkout = $checkout;
    }

    /**
     * Get the view / contents that represent the component.
     *
     * @return View|Closure|string
     */
    public function render()
    {
        return view('components.analytics');
    }
}
