---
type: Module
title: Folder comparison engine
description: The classes under App\Folders — reading, pairing, status, the tree of rows, filters, sorting and selection — how a caller uses them, and the decisions behind them.
tags: [codecompare, engine, folder-compare]
status: draft
generated: { by: claude/opus-5.6, at: 2026-12-26T00:00:00Z }
sources:
  - id: code
    resource: ../../app/Folders
    title: App\Folders
  - id: tests
    resource: ../../tests/Unit/Folders
    title: Unit tests of the engine
  - id: fixtures
    resource: ../../tests/Fixtures
    title: FolderFixture (real folders) and MemoryFolders (folders as arrays)
---

# What it is

Plain PHP that compares two folders by name, size and time, takes content results, and offers the list of rows a view draws. It starts no worker, touches no event loop and knows no window. It is handed listings and results.[^code]

# The classes

| Class | For |
|---|---|
| `Settings` | How a comparison reads, pairs and judges, with its defaults. `with()` gives a changed copy |
| `Listing`, `Entry`, `EntryKind`, `ReadError` | One folder level as plain data. `Listing::read($path, $settings)` is the only code in the classes of this table that touches the disk, and can run in a worker. These write to it: `App\Folders\Transfers` ([copy and move](/app/copy-and-move.md)), `Deletion` ([delete](/app/delete.md)) and `Alterations` ([the file actions](/app/file-actions.md)) |
| `TemporaryName`, `Leftovers` | The name of the app's own temporary files, `.codecompare-` and 16 hexadecimal digits in small letters, and what a listing does with them: none is an entry, and a stale one is removed |
| `Pairing`, `Pair`, `PairedBy`, `Names` | Pairs two listings by the ordered rules |
| `QuickTests` | Size, time and name case |
| `ContentResult` | What a content comparison found, and whether it counts as a match or a difference |
| `Status` | The status of a pair. `Status::ofPair()` is the decision order |
| `Row`, `Totals` | One row of the tree; for a folder, the counts and sizes of everything beneath it |
| `Tree` | The comparison: reading order, rows, opening and closing, visible rows, sorting, filters, results, refresh |
| `ReadQueue`, `FolderRead`, `VisibleRows` | Parts of the tree: what waits to be read, one request to read, the flat list |
| `Filters`, `DisplayFilter`, `FolderDisplay`, `NameFilter`, `FilterVerdict` | Which rows are compared, which are shown, and when the folders around them are |
| `Reach`, `Tally`, `Elapsed` | How much excluding a row leaves out; files, folders and bytes of some rows on one side; a length of time in words |
| `SortOrder`, `SortColumn`, `Side` | The order of rows, by column and side |
| `Selection` | Selected rows, per side, and the pairs a command acts on |
| `Count`, `SelectionCount` | Something found out by going over a selection some rows at a time; what a selection comes to |
| `KeptView` | What is selected and open, put back after folders were read again and rows were replaced by others of the same name |

A row's properties are public so that a view can read them. Only the tree writes them, because a change to one row has to be carried up to its ancestors.

# Using it

```php
$tree = new Tree($leftPath, $rightPath);

// Whenever a worker is free, and until isReading() is false:
foreach ($tree->nextReads(4) as $read) {
    // Listing::read($read->left, $tree->settings) and Listing::read($read->right, …) in workers.
    // A path is null on a side where the folder does not exist.
}

// As each listing comes back, in any order:
$tree->arrive($read, Side::LEFT, $listing);

// To draw:
$rows = $tree->visible($first, $count);   // of $tree->visibleCount()

// To act:
$selection = new Selection($tree);
$selection->selectAll();
$tree->read($selection->unreadFolders()); // then finish the reads
foreach ($selection->pairs() as $row) {
    $compared = $row->pair;               // compare the files, then:
    $tree->record($row, ContentResult::BINARY_SAME, $compared);
}
```

- `open()`, `close()`, `toggle()`, `openBeneath()`, `closeBeneath()`, `openAll()` and `closeAll()` change what is visible. Opening an unread folder asks for it first, and it opens when it arrives, so call `nextReads()` afterward.
- `refresh()` re-reads the open folders; `refresh($rows)` the given ones with every folder read beneath them, and `readAgain($folders)` the given folders alone. Call `nextReads()` afterward. A Full Refresh is a new `Tree`.
- `ignore($rows, true)` has rows count as the same with all that is beneath them, for as long as they are in the tree. `at($path, $side)` is the row at a path, as far as its folders are read.
- `stop()` abandons all reading. Folders left unread stay unknown until they are opened; `read([$tree->root])` takes the scan up again.
- `applyFilters()`, `sort()` and `applySettings()` take a new value object. `applySettings()` accepts only settings that decide a status; one that changes what is read or paired needs a new `Tree`.
- `row($id)` is null for a row that has left the tree. `record()`, `arrive()` and `Selection::rows()` pass over such rows.

# Decisions

| Decision | Reason |
|---|---|
| A folder with nothing beneath it counts as one in its ancestors' totals: *same* when it is empty on both sides, an orphan on one side, *unknown* when unread | The default mode compares structure. Without it, an empty orphan folder could not be reached under Show Differences, because its parent would be hidden |
| `FolderDisplay::FILES` shows a folder when more of a status is beneath it than there are empty folders of that status, which `Totals` counts apart | One count more keeps the rule as quick as the others, with no search for a file. A folder that is unread or cannot be opened is not counted as empty, since it may hold one |
| Commands act on what is shown under each `FolderDisplay` | They ask `Tree::shows()`, as for the other filters. Copying a folder under `FILES` leaves out the empty ones in it |
| `NameFilter::ofTyped()` leaves out `.DS_Store` unless it is named, and `typed()` does not say so | The field shows `*.*`. A filter that was emptied shows as `*.*;.DS_Store` |
| When a folder cannot be read on one side, its rows are left out on both and its status is *unknown* | Showing the readable side would call every file in it an orphan, which is a false answer |
| Case sensitivity is found for each level, by looking up one entry under its name in the opposite case. A side with no name that could show it goes along with the other | It asks the volume, costs one lookup, and is right where another volume is mounted inside the tree |
| Folders beneath an unscanned top-level orphan are not scanned either; each is read when opened | Their status is as well known as the top one's |
| With an include-folder mask such as `src/`, files in the base folder and in other folders are out, and other folders show only when they lead to something included | "Include only folders with this name, and what is in them", read literally |
| Such a folder is scanned even when it is a top-level orphan | Whether it belongs cannot be known without reading it |
| Masks ignore letter case exactly where the pairing of that level does, and match either Unicode form | One rule for names |
| A link is filtered by the file masks unless links are followed | It is listed as a link, not as a folder |
| A leading dot does not begin an extension: `.env` has none, for `*.` and for ignoring extensions | `.env` and `.git` would otherwise share an empty name |
| Sorting puts rows without a value on the sorted side last in both directions, and lets the name decide between equals | Blank rows on top would hide the answer to the click |
| When sorting by size, folders stay in name order | A folder's size grows while it is scanned, so its place would depend on when it was sorted |
| Shift-click replaces the selection with the range from where it was started, on the sides of both ends | The usual list behavior, with the rule that crossing the gutter selects both sides |
| A press with Command or Control begins a group: `toggle()` keeps what was selected before it, and `swipeTo()` adds the rows from the pressed one to the pointer to that, or removes them when the pressed row was selected. `extendTo()` and a plain `select()` end the group | The press and the swipe that follows it are one group; a row the swipe has left is as it was |
| Invert swaps each side of a row by itself | The selection is recorded per row and side |
| Limiting to a side moves rows selected only on the other side to it | Dropping them would leave nothing selected after a click on the wrong side |
| `record()` can be given the pair that was compared, and refuses the result when the row holds another by then | A refresh may land while a comparison is under way |
| Fractions of a second are dropped with `floor()` | It is what the file system does when it reports whole seconds |
| A socket, device or pipe has its own kind, which pairs only with its own kind and is never offered for content comparison | It must not be opened |
| A file or a link under one of the app's temporary names is not an entry: it is not paired, not counted in any total, and no name filter shows it | It is not the user's. The listing leaves it out, so a filter that names it finds nothing to include |
| A listing removes such a file when it is stale: a regular file whose status last changed more than an hour ago. `new Leftovers($staleAfter)`, the third argument of `Listing::read()`, sets another time in seconds | When the app and its workers are killed together, nothing else removes what they were writing. A file that is still being written changed a moment ago |
| Staleness goes by the time of the last status change, not by the modification time | A copy carries the modification time of its source, which may be years old. The system sets the time of the last change itself |
| A fresh temporary file, a link, and a stale file that cannot be removed stay where they are, and are left out all the same. Nothing is reported | The listing is of the user's files, and is the same whether or not the removal worked |
| A folder under such a name is listed, and so is a file whose name only resembles one, such as `.codecompare-notes`. Neither is ever removed | The app makes no folder under that name, and no file under any other |

Links are compared by exact time, and a missing time counts as equal.

Ignoring extensions in the pairing is built as a setting, off by default.

# Size

On a tree of fifty thousand rows, one status change with its ancestors costs a fraction of a millisecond, and a range of visible rows is a slice of a list. The list is made again, in about 30 ms, only when a row may have appeared, moved or gone. Deciding every status or filter again costs 0.2 to 0.3 s, and a single folder of fifty thousand files takes about half a second to add. These were measured on the development Mac on 2026-12-26; the tests assert that the operations finish correctly, not how long they take.[^tests]

# Tests

`tests/Unit/Folders`, one file for each part. `FolderFixture` makes real folders in the temporary directory and removes them. `MemoryFolders` writes two trees as arrays and answers the tree's reads without a disk.[^fixtures]

[^code]: App\Folders
[^tests]: Unit tests of the engine
[^fixtures]: FolderFixture (real folders) and MemoryFolders (folders as arrays)
