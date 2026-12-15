<?php

declare(strict_types=1);

namespace App\View\Components\Users;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\Component;

class Table extends Component
{
    /**
     * @var Collection|LengthAwarePaginator
     */
    public $users;

    /**
     * Create a new component instance.
     */
    public function __construct(Collection|LengthAwarePaginator $users, public array $context = [])
    {
        $this->users = $users;
    }

    /**
     * Get the view / contents that represent the component.
     *
     * @return View|string
     */
    public function render()
    {
        return view('components.users.table');
    }
}
