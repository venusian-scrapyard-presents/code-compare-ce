---
type: Module
title: Find, Go to Line and Rules
description: Searching the texts of a comparison and replacing what is found, going to a line, and choosing which differences count and how lines are aligned — the dialogs, the commands, how a long text is searched, and the decisions behind them.
tags: [codecompare, text-view, search, replace, rules, dialogs, commands]
status: draft
generated: { by: claude/opus-5.6, at: 2027-01-01T00:00:00Z }
sources:
  - id: searching
    resource: ../../app/Text/Searching
    title: App\Text\Searching
  - id: workspace
    resource: ../../app/Workspace
    title: TextFinder, TextRules, TextQuestion and the forms FindForm, GoToForm and RulesForm
  - id: commands
    resource: ../../app/Commands/TextSearchCommands.php
    title: TextSearchCommands
  - id: tests
    resource: ../../tests/Feature/Workspace/TextFinderTest.php
    title: TextFinderTest; also TextRulesTest beside it, tests/Feature/TextDialogsTest.php, tests/Unit/Text/Searching and tests/Unit/Workspace/Forms
---

# The commands

They are in the Search menu, which only a text comparison has, but for Rules, which is under View and on the [toolbar](toolbars.md).[^commands]

| Command | Shortcut | Does |
|---|---|---|
| Find… | Primary+F | Asks what to search for, and goes to the first match from the caret or the start of the selection |
| Find Next, Find Previous | Primary+G, Primary+Shift+G | Goes to the match after what is selected, or to the one before |
| Use Selection for Find | Primary+E | Takes what is selected in one line as what to search for |
| Replace… | Primary+Alt+F | Asks for a replacement too. *Find* goes to the first match, *Replace All* replaces every one |
| Replace and Find Next | Primary+Alt+G | Replaces the selected match and goes to the next. When no match is selected, it only goes there |
| Go to Line… | Primary+L | Asks for a line of a side, or a line and a column such as `120:8` |
| Rules… | | Asks how the texts are compared |

Find Next, Find Previous and Replace and Find Next need something to have been searched for. Replace and Find Next needs Full Edit.

# The parts

| Class | For |
|---|---|
| `Text\Searching\Query`, `SearchedSides` | What is searched for, how, on which sides, and what takes its place |
| `Text\Searching\Pattern` | A query made ready: the first and the last match in a line, and what a match is replaced with. It throws `SearchFailed`, whose message is for the user |
| `Text\Searching\Search`, `Hit` | Goes through the shown lines from a place, down or up, or lists every line with a match |
| `Workspace\TextFinder` | The commands. It holds the one query of the app |
| `Workspace\TextRules` | Asks for the rules and has the texts compared by them |
| `Workspace\TextQuestion`, `TextDialog` | The dialogs, each filled in as a form of `Workspace\Forms`. `Window\WindowTextQuestion` shows them |

# Searching

- Only lines that are shown are searched. Replace All says so when a filter hides some.
- A search goes down one side and then the other, and up the same way back. At the end it goes on from the other end, and says so, unless *Wrap around* is off.
- A match lies within one line and has at least one character. So an expression that matches nothing but the start of a line finds nothing.
- A regular expression is Perl-compatible. In its replacement `$1`, `${1}` and `\1` stand for a group, `$0` for all of the match, `\t` for a tab, and `\\` and `\$` for the characters themselves. A replacement cannot make a new line.
- An expression that would take too long on a line ends the search with a message.
- **A search takes turns with everything else on the loop.** `Search` yields after about a megabyte of text, and `TextFinder` goes on in the loop's next turn. It ends when the text or the rows changed meanwhile, the user went elsewhere in the tab, the tab closed, or another search began.

# Replacing

- Replace All is one step for both sides. `Editing\Rewriting` gives all the lines their other text at once and compares their rows again. Lines keep their rows.
- A side that can only be read is left out, and the notice says so. A side that looks binary is asked about first.
- No more than 500,000 lines are changed at once, since each is held for the undo.

# Rules

| In the dialog | `Text\Settings` |
|---|---|
| Spaces and tabs at the start of a line, within it, at its end; capital and small letters | `importance` |
| Line endings; any line on one side only | `compareLineEndings`, `orphansAlwaysImportant` |
| How lines are put side by side | `alignment` |
| Lines to look ahead, for the standard and the patience way | `skewTolerance` |
| Pair changed lines by how alike they are, for the same two | `closenessMatching` |
| Never put lines that differ side by side | `neverAlignDifferences` |

- The texts are compared again as they are now. Edits stay; the history is cleared, and the dialog says so when there is one.
- The rules belong to the comparison, and are remembered with its session.
- *Use these rules for new text comparisons too* stores them as `AppSettings::textRules()`. `Workspace::textSession()` makes every new text comparison with those, from home, from a folder or from recovered text.
- When comparing by the new rules fails, the session goes back to those the rows were found by.
- A comparison whose files could not be read is read again by the new rules.

# What was measured

On 2027-01-01, on the development Mac, without a window, with the same text of short lines on both sides:

| Lines a side | Matches | Listing them | The longest the loop was held up by it | Replacing them | Undo |
|---|---|---|---|---|---|
| 200,000 | 40,000 | 0.1 s | 6 ms | 0.4 s | 0.06 s |
| 1,000,000 | 100,000 | 0.6 s | 5 ms | 1.7 s | 0.2 s |

Replacing itself is done in one turn.

# Decisions

| Decision | Reason |
|---|---|
| Find and Replace are dialogs, not a bar in the view | The toolkit gives the keyboard to the first field of a dialog, and has no way to give it to a field of a window |
| The dialog closes when the search begins | Return then finds, and the keys for the next one work in the text |
| What is searched for is the same in every tab | A search goes on in the next file |
| Find begins with what is selected in a line, unless an expression is searched for | It is nearly always what is meant |
| While lines are selected whole, a search selects the row of a match | It is the row that counts there |
| Go to Line goes by the line's number in the file | That is the number a compiler or the gutter gives |
| Importance of text that is not whitespace cannot be turned off in the dialog | With it off no two texts would differ |
| New rules do not change whether unimportant differences are ignored | That has a command and a button of its own |

[^commands]: TextSearchCommands
