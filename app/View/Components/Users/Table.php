<?php

declare(strict_types=1);

namespace App\View\Components\Users;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\Component;

class Table extends Component
{
    /**
     * @var Collection<int, User>|LengthAwarePaginator<int, User>
     */
    public Collection|LengthAwarePaginator $users;

    /**
     * Create a new component instance.
     *
     * @param  Collection<int, User>|LengthAwarePaginator<int, User>  $users
     * @param  array{search?: string, page?: int, role?: string}  $context
     */
    public function __construct(Collection|LengthAwarePaginator $users, public array $context = [])
    {
        $this->users = $users;
    }

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View
    {
        return view('components.users.table');
    }
}
