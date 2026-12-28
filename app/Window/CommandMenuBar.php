<?php

namespace App\Window;

use App\Commands\Command;
use App\Commands\Group;
use App\Commands\Registry;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Menus\Separator;
use Surface\Toolkits\Menus\StandardItem;
use Surface\Toolkits\Menus\Toggle;

/**
 * The menu bar made of the registered commands, over the bar in config/ui-toolkits.php.
 */
class CommandMenuBar
{
    /**
     * @param  MenuBar  $base  The menus that are there whatever the commands: the application menu,
     *                         and the standard Edit menu.
     */
    public function __construct(
        private readonly Registry $commands,
        private readonly MenuBar $base,
    ) {}

    /**
     * The bar as it should be now, with the commands that belong to the active tab. A group whose menu
     * is in the base bar goes at the end of that menu.
     */
    public function build(): MenuBar
    {
        $menus = array_map($this->withCommands(...), $this->base->menus());

        foreach (Group::cases() as $group) {
            $items = $this->items($group);

            if (! $items) {
                continue;
            }

            $there = array_find_key($menus, fn (Menu $menu) => $menu->title === $group->value);

            if (is_null($there)) {
                $menus[] = Menu::make($group->value, ...$items);
            } else {
                $menus[$there] = $menus[$there]->items(Separator::make(), ...$items);
            }
        }

        usort($menus, fn (Menu $one, Menu $other) => $this->place($one) <=> $this->place($other));

        return MenuBar::make(...$menus);
    }

    /**
     * The bar while the settings have the keyboard: the application menu, and closing that window. The other
     * commands act on what the main window shows, and their keys are not to reach it from there.
     */
    public function forSettings(): MenuBar
    {
        return MenuBar::make(
            ...array_map($this->withCommands(...), array_values(array_filter($this->base->menus(), fn (Menu $menu) => $menu->application))),
            ...[Menu::make(Group::FILE->value, StandardItem::closeWindow()->shortcut('Primary+W'))],
        );
    }

    /**
     * A menu of the base bar, with the commands that take the place of its items.
     */
    private function withCommands(Menu $menu): Menu
    {
        $items = array_map(function (object $item): object {
            $command = $item instanceof StandardItem ? $this->commands->replacing($item->id) : null;

            return is_null($command) ? $item : $this->item($command);
        }, $menu->items);

        return $items === $menu->items ? $menu : new Menu(...[...get_object_vars($menu), 'items' => $items]);
    }

    /**
     * @return list<Item|Toggle|Separator>
     */
    private function items(Group $group): array
    {
        $items = [];

        foreach ($this->commands->inGroup($group) as $command) {
            if ($command->beginsSection && $items) {
                $items[] = Separator::make();
            }

            $items[] = $this->item($command);
        }

        return $items;
    }

    private function item(Command $command): Item|Toggle
    {
        $title = $this->commands->title($command->id);
        $item = is_null($command->checked)
            ? Item::make($title, $command->id)
            : Toggle::make($title, $command->id, $this->commands->isChecked($command->id));

        return $item
            ->shortcut($command->shortcut)
            ->enabled($this->commands->isEnabled($command->id));
    }

    /**
     * The application menu first, then the groups in their order, then any other menu.
     */
    private function place(Menu $menu): int
    {
        if ($menu->application) {
            return -1;
        }

        return array_find_key(Group::cases(), fn (Group $group) => $group->value === $menu->title) ?? count(Group::cases());
    }
}
