<?php

namespace App\Livewire\Users;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use UnexpectedValueException;

class Table extends Component
{
    use WithPagination;

    #[Locked]
    public string $role = 'customer';

    #[Url]
    public string $search = '';

    public function mount(string $role = 'customer'): void
    {
        $this->role = $role;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        Gate::authorize('viewAny', User::class);
        $role = auth()->user()->role === 'financial' ? 'customer' : $this->role;
        abort_unless(in_array($role, ['customer', 'admin'], true), 403);

        $users = User::query()->where('role', $role)
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $terms = preg_split('/\s+/u', trim($this->search));

                throw_if($terms === false, UnexpectedValueException::class, 'Unable to split search terms.');

                foreach ($terms as $term) {
                    $query->whereAny(['name', 'last_name', 'email', 'tax_id', 'phone', 'company', 'position'], 'like', '%'.$term.'%');
                }
            })
            ->latest('id')
            ->paginate(100)
            ->withQueryString();

        return view('livewire.users.table', ['users' => $users]);
    }
}
