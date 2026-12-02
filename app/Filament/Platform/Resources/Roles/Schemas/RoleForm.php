<?php

namespace App\Filament\Platform\Resources\Roles\Schemas;

use App\Enums\PermissionGroup;
use App\Models\Permission;
use App\Models\Role;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\GridDirection;
use Filament\Support\Icons\Heroicon;

class RoleForm
{
    public static function configure(Schema $schema): Schema
    {
        // The name first, then what the role grants: the permissions are the
        // page, so they take the full width rather than sharing it with an
        // aside holding one field.
        return $schema
            ->columns(1)
            ->components([
                Section::make('Role')
                    ->icon(Heroicon::OutlinedIdentification)
                    ->compact()
                    ->columns(['default' => 1, 'lg' => 3])
                    ->schema([
                        // Role names are referenced as strings from code and from
                        // the seeder, so they follow one shape: lowercase, hyphenated.
                        // A built-in role's name is what code checks with
                        // hasRole(), so it is read-only here while everything
                        // it grants stays editable below. disabled() also stops
                        // the field being dehydrated, so a tampered request
                        // cannot rename one either.
                        TextInput::make('name')
                            ->required()
                            ->maxLength(64)
                            ->unique(ignoreRecord: true)
                            ->prefixIcon(Heroicon::OutlinedIdentification)
                            ->placeholder('night-manager')
                            ->rule('regex:/^[a-z0-9]+(-[a-z0-9]+)*$/')
                            ->disabled(fn (?Role $record): bool => self::isBuiltIn($record))
                            // Why the box is locked, named on hover rather than
                            // as a line of prose under it (.ai/rules/filament.md).
                            ->hintIcon(
                                fn (?Role $record): ?Heroicon => self::isBuiltIn($record) ? Heroicon::OutlinedLockClosed : null,
                                tooltip: 'Code refers to this role by name, so the name is fixed. What it grants is yours to change.',
                            )
                            ->validationMessages([
                                'regex' => 'Use lowercase letters, numbers and hyphens only.',
                            ]),
                    ]),

                Section::make('Permissions')
                    ->icon(Heroicon::OutlinedKey)
                    ->compact()
                    ->schema([
                        Tabs::make('permissionGroups')
                            ->contained(false)
                            ->tabs(self::permissionTabs()),
                    ]),
            ]);
    }

    /**
     * One tab per category, each a grid of checkboxes with what each one allows.
     *
     * The layout Filament Shield draws, over this application's own
     * `subject.ability` permissions: a category is a tab whose badge counts
     * what is ticked, a permission is a checkbox with its plain-language
     * description, and each tab has its own select-all.
     * A category with nothing in it is left out rather than shown empty.
     *
     * The lists are deliberately not bound with ->relationship(): Filament would
     * write the pivot directly, leaving Spatie's registrar holding the previous
     * set for the rest of the request. CreateRole and EditRole collect the ids
     * back with pullPermissionIds() and hand them to SetRolePermissions.
     *
     * @return list<Tab>
     */
    private static function permissionTabs(): array
    {
        $byGroup = self::permissionsByGroup();

        return array_values(array_filter(array_map(
            static function (PermissionGroup $group) use ($byGroup): ?Tab {
                $permissions = $byGroup[$group->value] ?? [];

                if ($permissions === []) {
                    return null;
                }

                $statePath = self::statePathFor($group);

                return Tab::make($group->label())
                    ->icon($group->icon())
                    ->badge(fn (Get $get): ?int => count(is_array($get($statePath)) ? $get($statePath) : []) ?: null)
                    ->badgeColor($group->color())
                    ->schema([
                        CheckboxList::make($statePath)
                            ->hiddenLabel()
                            ->options(array_map(fn (Permission $permission): string => $permission->label(), $permissions))
                            ->descriptions(array_filter(array_map(fn (Permission $permission): ?string => $permission->description(), $permissions)))
                            ->bulkToggleable()
                            ->columns(['default' => 1, 'md' => 2])
                            ->gridDirection(GridDirection::Row)
                            ->live(),
                    ]);
            },
            PermissionGroup::ordered(),
        )));
    }

    /**
     * Whether this is a role code refers to by name.
     */
    private static function isBuiltIn(?Role $record): bool
    {
        return $record instanceof Role && $record->isBuiltIn();
    }

    /**
     * Every permission that exists, bucketed by category and keyed by id.
     *
     * once(): the tabs are built more than once per request while the form is
     * rendered and validated.
     *
     * @return array<string, array<int, Permission>>
     */
    private static function permissionsByGroup(): array
    {
        return once(function (): array {
            $byGroup = [];

            foreach (Permission::query()->select(['id', 'name'])->orderBy('name')->get() as $permission) {
                $byGroup[$permission->group()->value][$permission->id] = $permission;
            }

            return $byGroup;
        });
    }

    /**
     * The form state path a category's checkbox list writes to.
     *
     * Hyphens are not valid in a Livewire state path, so the group's backing
     * value is underscored on the way in.
     */
    public static function statePathFor(PermissionGroup $group): string
    {
        return 'permissions_'.str_replace('-', '_', $group->value);
    }

    /**
     * Take the chosen permission ids out of submitted form data.
     *
     * The ids arrive spread across one key per category, and nothing downstream
     * wants them that way: this collects them into the single list
     * SetRolePermissions takes, and removes the per-category keys so what is
     * left is only real columns on the role.
     *
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    public static function pullPermissionIds(array &$data): array
    {
        $ids = [];

        foreach (PermissionGroup::cases() as $group) {
            $key = self::statePathFor($group);

            if (! array_key_exists($key, $data)) {
                continue;
            }

            foreach (is_array($data[$key]) ? $data[$key] : [] as $id) {
                if (is_numeric($id)) {
                    $ids[] = (int) $id;
                }
            }

            unset($data[$key]);
        }

        return array_values(array_unique($ids));
    }

    /**
     * Spread a role's permission ids back across the per-category keys.
     *
     * @return array<string, list<int>>
     */
    public static function spreadPermissionIds(Permission ...$permissions): array
    {
        $spread = [];

        foreach (PermissionGroup::cases() as $group) {
            $spread[self::statePathFor($group)] = [];
        }

        foreach ($permissions as $permission) {
            $spread[self::statePathFor($permission->group())][] = $permission->id;
        }

        return $spread;
    }
}
