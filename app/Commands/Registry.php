<?php

namespace App\Commands;

use App\Workspace\Comparison;
use App\Workspace\Tab;
use App\Workspace\Workspace;
use InvalidArgumentException;

/**
 * Every command, by its id. An id is all that is needed to run one: the workspace says what it acts on.
 */
class Registry
{
    /** @var array<string, Command> */
    private array $commands = [];

    public function __construct(private readonly Workspace $workspace) {}

    public function add(Command ...$commands): self
    {
        foreach ($commands as $command) {
            if ($this->has($command->id)) {
                throw new InvalidArgumentException("There is already a command [{$command->id}].");
            }

            $this->commands[$command->id] = $command;
        }

        return $this;
    }

    public function has(string $id): bool
    {
        return isset($this->commands[$id]);
    }

    public function get(string $id): Command
    {
        return $this->commands[$id] ?? throw new InvalidArgumentException("There is no command [{$id}].");
    }

    /**
     * @return list<Command>
     */
    public function all(): array
    {
        return array_values($this->commands);
    }

    /**
     * The commands of a group that belong to the active tab, enabled or not.
     *
     * @return list<Command>
     */
    public function inGroup(Group $group): array
    {
        return array_values(array_filter(
            $this->commands,
            fn (Command $command) => $command->group === $group && $this->belongs($command, $this->workspace->active),
        ));
    }

    /**
     * The command that takes the place of an item of the base menu bar while the active tab is shown.
     */
    public function replacing(string $item): ?Command
    {
        if ($this->isForField($item)) {
            return null;
        }

        return array_find(
            $this->commands,
            fn (Command $command) => $command->replaces === $item && $this->belongs($command, $this->workspace->active),
        );
    }

    /**
     * What a command is called now.
     */
    public function title(string $id): string
    {
        $command = $this->get($id);

        return is_null($command->caption) || ! $this->belongs($command, $this->workspace->active)
            ? $command->title
            : ($command->caption)($this->workspace);
    }

    /**
     * Whether a command can run now.
     *
     * @param  Tab|null  $tab  The tab to run it on, for a command that works on any. Null for the active one.
     */
    public function isEnabled(string $id, ?Tab $tab = null): bool
    {
        $command = $this->get($id);
        $tab ??= $this->workspace->active;

        if ($tab !== $this->workspace->active && ! $command->onAnyTab) {
            throw new InvalidArgumentException("The command [{$id}] works on the active tab only.");
        }

        return $this->belongs($command, $tab)
            && (is_null($command->enabled) || ($command->enabled)($this->workspace, $tab));
    }

    /**
     * Whether what a command sets is on now. False for a command that sets nothing.
     */
    public function isChecked(string $id): bool
    {
        $command = $this->get($id);

        return $this->belongs($command, $this->workspace->active)
            && ! is_null($command->checked)
            && ($command->checked)($this->workspace);
    }

    /**
     * Run a command, unless it is not enabled now. Whether it ran is returned.
     *
     * @param  Tab|null  $tab  The tab to run it on, for a command that works on any. Null for the active one.
     */
    public function run(string $id, ?Tab $tab = null): bool
    {
        if (! $this->isEnabled($id, $tab)) {
            return false;
        }

        ($this->get($id)->run)($this->workspace, $tab ?? $this->workspace->active);

        return true;
    }

    /**
     * Whether an item of the base menu bar edits the field that is being typed in now, which the toolkit does
     * by itself.
     */
    private function isForField(string $item): bool
    {
        $content = $this->workspace->active->content;

        return $content instanceof Comparison && ! $content->hasKeyboard
            && in_array($item, ['standard.undo', 'standard.redo', 'standard.cut', 'standard.copy', 'standard.paste', 'standard.select-all'], true);
    }

    private function belongs(Command $command, Tab $tab): bool
    {
        return is_null($command->tab) || $command->tab === $tab->kind();
    }
}
