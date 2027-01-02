---
type: Module
title: Text documents and line comparison
description: The first part of App\Text — reading a file into lines and writing it back byte for byte, which characters count, and comparing and identifying lines — how a caller uses it, how text is represented, and the decisions behind it.
tags: [codecompare, engine, text-compare]
status: draft
generated: { by: claude/opus-5.6, at: 2026-12-26T00:00:00Z }
sources:
  - id: code
    resource: ../../app/Text
    title: App\Text
  - id: tests
    resource: ../../tests/Unit/Text
    title: Unit tests of the engine
  - id: fixtures
    resource: ../../tests/Fixtures/ByteFiles.php
    title: ByteFiles (files written byte for byte)
---

# What it is

Plain PHP that turns a file into lines, says which characters of a line count, compares two lines, and gives the file back as bytes. It starts no worker, touches no event loop and knows no window. Aligning two files and differences inside a line are in [text alignment](text-alignment.md); undo and putting a file on disk are in [text editing](text-editing.md).[^code]

# The classes

| Class | For |
|---|---|
| `Document` | A file as lines, with its encoding, byte order mark and endings. Reads, edits, gives bytes |
| `Keeping\LineBlocks` | The lines as they were read, in blocks of 128 that are made when asked for. Of each block its place is always known; the 256 used last are held |
| `Keeping\LineRanges` | The lines as they are now: ranges as read, which stay in their blocks, and ranges of lines that edits put in |
| `Keeping\PrivateCopy` | The text apart from its file: in memory up to 4 MB, beyond that in a temporary file only the user can read |
| `Keeping\FileText` | The bytes of a file some megabytes at a time, each piece ending where a line does |
| `Line`, `LineEnding` | One line: its text and how it ends |
| `Encoding` | The encodings a file can be read and written in; decoding, encoding, and whether text can be held |
| `EncodingDetection` | Finds the encoding from the bytes, by the ordered rules |
| `BinaryCheck` | Whether a file looks binary |
| `ReadFailed`, `ReadOnlyDocument`, `UnwritableText`, `UnwritableCharacter` | A file that could not be read; an edit that is refused; text the encoding cannot hold, with each character and its first place |
| `Importance` | Which of the four classes of characters count, and whether letter case does |
| `Span`, `CharacterClass` | A stretch of a line whose characters share a class and the two flags |
| `Settings` | `Importance`, and the switches for line endings, orphans and ignoring unimportant differences |
| `LineComparer`, `LineResult` | Compares the two lines of a row, or judges the only one |
| `RowState` | How a row is shown, from its result and the sides it has a line on |
| `LineKey`, `LineWeight` | What the alignment asks of a line: key text, importance, weight |

# Using it

```php
$left = Document::read($leftPath);                    // throws ReadFailed
$right = Document::read($rightPath, Encoding::SHIFT_JIS); // an encoding the user chose

$settings = new Settings;                             // the defaults of a new comparison
$comparer = new LineComparer($settings);
$result = $comparer->compare($left->line(0), $right->line(0)); // null for a side with a gap
$state = RowState::of($result->under($settings), left: true, right: true);

$key = LineKey::of($left->line(0)->text, $settings->importance);
$key->matches($other);                                // and $key->weight

$left->replace(0, 'new text');
$left->insert(1, 'a new line');                       // before line 1; at count(), after the last
$left->delete(2);
$bytes = $left->toBytes();                            // throws UnwritableText
```

- A worker can read a file and hand the document over. It calls `giveAway()` first, and the temporary file of a long text then belongs to the document that comes out. A `clone` is a copy that later edits do not reach.
- `texts()` goes over the lines of a long file without making an object for each, and `pieces()` gives its bytes a piece at a time. `lines()` makes them all: it is for a short file or a stretch.
- `line()` gives the same object for a line as long as anyone holds it, which is how edits and undo tell lines apart.
- `linesPutIn()` are the lines that edits put in. `hold()` takes lines as read among them.
- `sharedStart()` says how many of the first lines two documents have alike, in whole blocks.
- `splice($from, $count, $lines)` puts lines, endings included, in the place of others. `replace()`, `insert()`, `delete()` and every edit and undo in [editing](text-editing.md) go through it.
- `settled($from, $count, $lines)` says what such a splice really comes to, when an ending in or beside the stretch has to change, and changes nothing itself. `splice()` uses it; an editor asks it first, so that it can undo that too. `Document::split($text)` cuts a text into such lines, as pasted text needs.
- `toBytes($encoding)` gives the bytes in another encoding without changing the document; `useEncoding($encoding)` makes that encoding the document's own, once a save in it has worked.
- `isReadOnly()` is true when the file holds bytes its encoding cannot give back; `firstDamagedLine` says where. Edits throw `ReadOnlyDocument`. Reading the file again in an encoding that fits lifts it. `toBytes()` gives such a file back exactly as it was read.
- Keep the `LineResult` that `compare()` gives, and pass it through `under($settings)` to show, move and filter. *Ignore unimportant differences* can then be switched without comparing again.
- `Line::start($limit)` gives the beginning of a very long line, for matching inside a line and for drawing. `isLongerThan($limit)` says whether something was left out.

# How text is held

Text is UTF-8 in ordinary PHP strings. The app's measuring and drawing take UTF-8, most files are UTF-8 already and need no conversion, and comparing two strings is one operation.

| Term | Meaning |
|---|---|
| Line number | Counted from 0. The messages of exceptions count from 1 |
| Position | A byte offset into the line's text, from 0. It always stands at the start of a character or at the end of the text, so `substr()` can use it |
| Character | One Unicode code point |

- A character outside the Basic Multilingual Plane is one character of four bytes. It is not counted as two units; no result depends on that.
- A combining accent is a character of its own, with its own flags. `é` as one character and as `e` with an accent are different text, and an important difference. `Line::start()` does not cut between a letter and its accents.
- A tab is one character of one byte. How wide it is drawn is for the view.

# Long files

Nothing about a file is as long as the file, but for its temporary copy. It is read 8 MB at a time; of every 128 lines a few numbers are kept; and at most 32,768 lines as read are held as text. Editing changes the ranges it touches and moves those below, so typing in the middle of ten million lines takes no longer than in a hundred.

The copy goes with the document that owns it. One that was left behind by an app that was ended is swept away when the app starts, once it is an hour old and no other run has it open.

Only the widest line is not followed exactly: in a file of more than 20,000 lines a line that was there when it was read still counts after it was taken out.

# Decisions

| Decision | Reason |
|---|---|
| A file is damaged when encoding its decoded text does not give the same bytes | One test covers every encoding, and it is the question that matters: would a save lose something. A real U+FFFD in a file is not damage |
| A chosen encoding that does not fit either still leaves the document read-only | A save would lose bytes just the same |
| Windows-1252 takes all 256 bytes; the five it gives no character become the control characters of the same number | They come back unchanged, so nothing is lost and the file can be edited |
| The old five- and six-byte forms, and a sequence cut off by the end of the file, still count as UTF-8 in detection, and then make the document read-only | The detection rules say so; what cannot be decoded is caught by the test above |
| An XML declaration must start the file, after whitespace at most. One naming UTF-16, or an encoding not in `Encoding`, is passed over | A declaration that can be read byte by byte is not in UTF-16. Later rules give a better answer than failing |
| `Encoding` lists fifteen encodings | Unicode, the common Western, Central European, Cyrillic and Turkish ones, and one each for Japanese (two), Chinese (two) and Korean, all known to the converter |
| A mark is skipped only when it is the mark of the encoding used | With a chosen Windows-1252, the bytes `EF BB BF` are text |
| A damaged ending (CR CR LF) belongs to the Windows style. New lines after it get a whole CR LF, and it does not make a file mixed. *Compare line endings* still tells the two apart | It is one damaged Windows ending; the damage should not spread |
| The ending style and whether a file is mixed follow the lines as they are now | "The first ending found" is then always true of the text |
| The last line has no ending and every other line has one. A line inserted after the last gives the old last line an ending; deleting the last takes the ending off the line above | It is what the bytes can express. Deleting the empty last line removes the final newline |
| No line that ends in CR stands directly above an empty line that ends in LF or CR LF. Where an edit would bring that about, one of the two endings changes to the style of the file: the lower when that style is CR, the upper otherwise | The bytes would be CR LF, or CR CR LF, and be read back as one ending, so a line would be lost. A file just read never holds such a pair |
| When that change puts the next line above or below in the same place, it changes too | A run of empty lines would otherwise still lose one |
| The style is the one the file had before the edit | New lines of the same edit get that one |
| The text given to an edit cannot hold a line ending | A paste of several lines is several inserts |
| Characters that cannot be written are reported once each, at the first place | It is the list a dialog shows |
| A row's result is always decided on whole lines; the limit gives text, not a `Line` | The cost grows only with the length, and a result from the beginnings alone could call two different lines the same. The limit is for work that grows faster |
| The limit counts bytes, 4,096 unless the caller says otherwise | One limit for long lines, which the caller can change |
| Without letter case, characters are folded one to one: `Σ`, `σ` and `ς` match, `ß` and `SS` do not | Dotless `ı` does not match `I`, which upper-casing would have done |
| An empty line weighs 2 whatever its priority | The formula speaks of important and unimportant lines; the table gives empty text its own weight |
| `RowState::of()` is null for a result that is not known yet | *Unchanged* would be a false answer |
| A pipe, a socket or a device is refused as "not a file" | Reading one may never end |

`0x1A` is not treated as the end of a file: a save would drop what follows it.

`int x` and `intx` differ only unimportantly, and a line ending that differs is not reported unless the setting asks for it.

# Size

Measured on the development Mac on 2026-12-26 with a file of 20,000 lines and 1 MB: reading and splitting takes about 10 ms, in Windows-1252 or UTF-16 about 13 ms; the key of every line 19 ms; the spans of every line 90 ms, though only the lines on screen need them; comparing every line with one that differs 32 ms; giving the bytes 1 ms. On 2027-01-01, reading a file of 3,000,000 lines and 161 MB: 0.45 s. The tests assert that the operations finish correctly, not how long they take.[^tests]

# Settings for alignment

`Settings` also carries what aligning needs: the alignment mode, the skew tolerance, closeness matching and never aligning differences. They are described in [text alignment](text-alignment.md).

# Tests

`tests/Unit/Text`, one file for each part. Every file is written out as bytes in the test. `ByteFiles` puts them on disk in a temporary folder and removes it.[^fixtures]

[^code]: App\Text
[^tests]: Unit tests of the engine
[^fixtures]: ByteFiles (files written byte for byte)
