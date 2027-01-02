<?php

namespace App\Sessions;

use App\Models\StoredSession;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * The sessions the app remembers between runs. It holds how two things were compared, never what the
 * comparison found.
 */
class Sessions
{
    /**
     * @param  int  $limit  How many sessions of each kind are remembered by themselves; 0 for none.
     *                      Sessions the user named are always kept and are not counted.
     */
    public function __construct(private readonly int $limit = 20)
    {
        if ($limit < 0) {
            throw new InvalidArgumentException("The number of remembered sessions cannot be {$limit}.");
        }
    }

    /**
     * The remembered sessions of every kind, the last used first.
     *
     * @return list<Session>
     */
    public function all(): array
    {
        return StoredSession::query()->orderByDesc('place')->get()->map($this->session(...))->all();
    }

    /**
     * The remembered sessions of a kind, the last used first.
     *
     * @return list<Session>
     */
    public function recent(SessionKind $kind = SessionKind::FOLDERS): array
    {
        return StoredSession::query()
            ->where('kind', $kind->value)
            ->orderByDesc('place')
            ->get()
            ->map($this->session(...))
            ->all();
    }

    /**
     * Put a session at the top of the list. An entry for the same comparison is replaced. A session
     * with an empty side is not remembered.
     */
    public function remember(Session $session): void
    {
        if (! $session->isComplete() || ($this->limit === 0 && is_null($session->name))) {
            return;
        }

        $stored = $this->find($session) ?? new StoredSession;
        $stored->fill([
            'kind' => $session->kind()->value,
            'left_path' => $session->left,
            'right_path' => $session->right,
            'name' => $session->name,
            'settings' => SettingsCodec::write($session->settings),
            'opened_at' => $session->openedAt?->getTimestamp(),
            'place' => (int) StoredSession::query()->max('place') + 1,
        ])->save();

        $this->dropOldest($session->kind());
    }

    /**
     * Store the settings of a session that is remembered, and leave it in its place.
     */
    public function update(Session $session): void
    {
        $this->find($session)?->update(['settings' => SettingsCodec::write($session->settings)]);
    }

    /**
     * Take a session off the list. Nothing it compares is touched.
     */
    public function forget(Session $session): void
    {
        $this->find($session)?->delete();
    }

    private function find(Session $session): ?StoredSession
    {
        return StoredSession::query()
            ->where('kind', $session->kind()->value)
            ->where('left_path', $session->left)
            ->where('right_path', $session->right)
            ->where('name', $session->name)
            ->first();
    }

    private function dropOldest(SessionKind $kind): void
    {
        $unnamed = StoredSession::query()
            ->where('kind', $kind->value)
            ->whereNull('name')
            ->orderByDesc('place')
            ->pluck('id')
            ->all();

        StoredSession::query()->whereIn('id', array_slice($unnamed, $this->limit))->delete();
    }

    private function session(StoredSession $stored): Session
    {
        $kind = SessionKind::from($stored->kind);
        $settings = SettingsCodec::read($kind->settingsClass(), $stored->settings);

        $session = $kind === SessionKind::FOLDERS
            ? Session::folders($stored->left_path, $stored->right_path, $settings)
            : Session::text($stored->left_path, $stored->right_path, $settings);
        $session = $session->with(name: $stored->name);

        return is_null($stored->opened_at) ? $session : $session->opened(new DateTimeImmutable("@{$stored->opened_at}"));
    }
}
