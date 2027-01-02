<?php

namespace App\Sessions;

use App\Folders\Contents\Method;
use App\Models\StoredSetting;
use App\Text\Settings as TextRules;
use InvalidArgumentException;

/**
 * What the app remembers between runs that belongs to no session.
 */
class AppSettings
{
    /**
     * @param  int  $folderLimit  How many recent folders are kept; 0 for none.
     */
    public function __construct(private readonly int $folderLimit = 20)
    {
        if ($folderLimit < 0) {
            throw new InvalidArgumentException("The number of recent folders cannot be {$folderLimit}.");
        }
    }

    /**
     * Where the window last was, or null when it has not been open before.
     */
    public function windowFrame(): ?WindowFrame
    {
        $stored = $this->recall('window_frame');

        return is_array($stored) ? SettingsCodec::read(WindowFrame::class, $stored) : null;
    }

    public function rememberWindowFrame(WindowFrame $frame): void
    {
        $this->remember('window_frame', SettingsCodec::write($frame));
    }

    /**
     * How much of home's width the session list has, as the user left the divider: from a tenth to six
     * tenths, and a fifth until they move it.
     */
    public function homePanelShare(): float
    {
        $stored = $this->recall('home_panel_share');

        return is_int($stored) || is_float($stored) ? min(0.6, max(0.1, (float) $stored)) : 0.2;
    }

    public function rememberHomePanelShare(float $share): void
    {
        $this->remember('home_panel_share', min(0.6, max(0.1, $share)));
    }

    /**
     * Whether the app is light, dark, or as the system is. Dark until something else is chosen.
     */
    public function appearance(): AppearanceChoice
    {
        $stored = $this->recall('appearance');

        return (is_string($stored) ? AppearanceChoice::tryFrom($stored) : null) ?? AppearanceChoice::DARK;
    }

    public function rememberAppearance(AppearanceChoice $choice): void
    {
        $this->remember('appearance', $choice->value);
    }

    public function contentCompareChoice(): ContentCompareChoice
    {
        return SettingsCodec::read(ContentCompareChoice::class, $this->recall('content_compare'));
    }

    /**
     * How contents were last compared, or null when they have not been before.
     */
    public function lastContentMethod(): ?Method
    {
        return is_null($this->recall('content_compare')) ? null : $this->contentCompareChoice()->method;
    }

    public function rememberContentCompareChoice(ContentCompareChoice $choice): void
    {
        $this->remember('content_compare', SettingsCodec::write($choice));
    }

    /**
     * Whether what is deleted goes to the system's trash, which it does until the user says otherwise.
     */
    public function deletesToTrash(): bool
    {
        return $this->recall('deletes_to_trash') !== false;
    }

    public function rememberDeletesToTrash(bool $toTrash): void
    {
        $this->remember('deletes_to_trash', $toTrash);
    }

    /**
     * Whether a backup of a file is kept before a save replaces it, which it is not until the user says so.
     */
    public function keepsBackups(): bool
    {
        return $this->recall('keeps_backups') === true;
    }

    public function rememberKeepsBackups(bool $keeps): void
    {
        $this->remember('keeps_backups', $keeps);
    }

    /**
     * The rules a new text comparison begins with. Whether unimportant differences are shown is not one of them.
     */
    public function textRules(): TextRules
    {
        return SettingsCodec::read(TextRules::class, $this->recall('text_rules'));
    }

    public function rememberTextRules(TextRules $rules): void
    {
        $this->remember('text_rules', SettingsCodec::write($rules->with(ignoreUnimportant: false)));
    }

    /**
     * The folders last compared, the newest first.
     *
     * @return list<string>
     */
    public function recentFolders(): array
    {
        $stored = $this->recall('recent_folders');

        return is_array($stored) ? array_values(array_filter($stored, is_string(...))) : [];
    }

    public function rememberFolder(string $path): void
    {
        $path = Session::path($path);

        if ($path === '') {
            return;
        }

        $others = array_diff($this->recentFolders(), [$path]);
        $this->remember('recent_folders', array_slice([$path, ...$others], 0, $this->folderLimit));
    }

    private function recall(string $key): mixed
    {
        return StoredSetting::query()->firstWhere('key', $key)?->value;
    }

    private function remember(string $key, mixed $value): void
    {
        StoredSetting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
