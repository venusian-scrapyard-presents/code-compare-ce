<?php

namespace App\Window;

use App\Commands\Registry;
use App\Commands\Submenu;
use App\Workspace\ContentQuestion;
use App\Workspace\DeleteQuestion;
use App\Workspace\FolderQuestion;
use App\Workspace\Questions;
use App\Workspace\TextQuestion;
use App\Workspace\TransferQuestion;
use App\Workspace\Workspace;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemClicked;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemToggled;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Menus\Separator;
use Surface\Toolkits\Menus\Toggle;
use Surface\Toolkits\Navigation\Navigator;
use Voyager\Contracts\Core\FrameworkCore;

/**
 * Puts the commands in the window's menu bar, keeps the bar true as the workspace changes, and runs the
 * command of the menu item that is chosen, in the bar or in a context menu.
 */
class CommandMenus
{
    private CommandMenuBar $menu;

    public function __construct(private readonly FrameworkCore $app) {}

    /**
     * Connect them. The window takes the default bar as it opens, so this comes before that.
     */
    public function connect(): void
    {
        $this->menu = new CommandMenuBar(
            $this->app->make(Registry::class),
            $this->app['config']->get('ui-toolkits.menus.default') ?? MenuBar::make(),
        );
        $this->app['config']->set('ui-toolkits.menus.default', $this->menu->build());
        $this->app['config']->set('ui-toolkits.menus.aliases.settings', $this->menu->forSettings());
        $this->app->make(WindowGuard::class)->connect();

        $this->app->make(Workspace::class)->onChange(function (): void {
            $bar = $this->menu->build();

            if ($bar != $this->app['config']->get('ui-toolkits.menus.default')) {
                $this->show($bar);
            }
        });

        $this->app['signals']->listen(MenuItemClicked::class, fn (MenuItemClicked $clicked) => $this->run($clicked->id));

        // The toolkit turns a checked item over by itself, but the command decides what is checked:
        // choosing the one that is on already leaves it on.
        $this->app['signals']->listen(MenuItemToggled::class, function (MenuItemToggled $toggled): void {
            if ($this->run($toggled->id)) {
                $this->show($this->menu->build());
            }
        });
    }

    /**
     * A context menu of commands, as they are now.
     *
     * @param  list<list<string|Submenu>>  $sections  The ids in their order. A line is drawn between the lists.
     */
    public function contextMenu(string $title, array $sections): Menu
    {
        $items = [];

        foreach ($sections as $section) {
            if ($items) {
                $items[] = Separator::make();
            }

            foreach ($section as $one) {
                $items[] = $one instanceof Submenu ? $this->submenu($one) : $this->item($one);
            }
        }

        return Menu::make($title, ...$items);
    }

    /**
     * An item that opens to show others. It can be opened when any of them can be chosen.
     */
    private function submenu(Submenu $submenu): Menu
    {
        $items = array_map($this->item(...), $submenu->ids);

        return Menu::make($submenu->title, ...$items)->enabled(array_any($items, fn (Item|Toggle $item) => $item->enabled));
    }

    private function item(string $id): Item|Toggle
    {
        $commands = $this->app->make(Registry::class);
        $command = $commands->get($id);
        $title = $commands->title($id);
        $item = is_null($command->checked) ? Item::make($title, $id) : Toggle::make($title, $id, $commands->isChecked($id));

        return $item->shortcut($command->keys())->enabled($commands->isEnabled($id));
    }

    /**
     * Run the command with an id, for a menu item or a button. Whether there is one is returned. While the
     * user is being asked something the menu bar can still be reached, and nothing in it is done.
     */
    public function run(string $id): bool
    {
        $commands = $this->app->make(Registry::class);

        if (! $commands->has($id)) {
            return false;
        }

        $questions = [Questions::class, ContentQuestion::class, TransferQuestion::class, DeleteQuestion::class, FolderQuestion::class, TextQuestion::class];

        if (! array_any($questions, fn (string $question) => $this->app->make($question)->isAsking())) {
            $commands->run($id);
        }

        return true;
    }

    /**
     * Replace the default bar, and give the open window the new one.
     */
    private function show(MenuBar $bar): void
    {
        $this->app['config']->set('ui-toolkits.menus.default', $bar);
        $navigator = $this->app->make(Navigator::class);

        if ($navigator->attached('main')) {
            $navigator->kit('main')->setMenu($bar);
        }
    }
}
