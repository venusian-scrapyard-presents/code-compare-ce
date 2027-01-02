---
type: Module
title: Recovery of unsaved text
description: How the unsaved text of open comparisons is written down while it is edited, what becomes of it when the app ends in any way, how the next start offers it, and the decisions behind that.
tags: [codecompare, recovery, unsaved-text, saving, home, storage]
status: draft
generated: { by: claude/opus-5.6, at: 2026-12-26T00:00:00Z }
sources:
  - id: domain
    resource: ../../app/Text/Recovery
    title: App\Text\Recovery
  - id: workspace
    resource: ../../app/Workspace/RecordKeeper.php
    title: RecordKeeper, with KeptText and Recovery beside it
  - id: provider
    resource: ../../app/Providers/RecoveryServiceProvider.php
    title: RecoveryServiceProvider, and config/recovery.php
  - id: view
    resource: ../../resources/components/home-view.sharp.php
    title: The offer on home
  - id: tests
    resource: ../../tests/Unit/Text/Recovery
    title: Unit tests; also RecordKeeperTest and RecoveryTest in tests/Feature/Workspace, and tests/Feature/WorkspaceViewTest.php
  - id: runs
    resource: the app on AppKit, driven from inside its own process on scratch storage on 2026-12-26
    title: Runs of the app
---

# The parts

| Class | For |
|---|---|
| `Text\Recovery\Record` | The unsaved text of one side at one moment, as bytes and back: both paths, encoding, byte order mark, line ending style, the stamp of the file that was edited, the time |
| `Text\Recovery\RecordStore` | The records on disk: writing, removing, taking over, and finding those of runs that have ended |
| `Text\Recovery\LostComparison`, `LeftBehind` | What was found: the records of one comparison, one side or both; all of them, and the files that could not be read |
| `Text\Recovery\RecoverySource`, `RecoveredPair` | Reading the files as they are now under the recovered text, in a worker (`Gigs\RecoverPair`); the `EditableComparison` it comes to |
| `Text\Recovery\RecordNotWritten`, `UnreadableRecord` | A record that could not be written; bytes that are not a whole record |
| `Workspace\RecordKeeper`, `KeptText` | Writes the records of open comparisons, and removes them |
| `Workspace\Recovery` | What home offers: opening and discarding |

Nothing of this writes to a file that is compared. Only a save does.[^domain]

# While text is edited

- A comparison with unsaved text has a timer on the loop. It writes the sides whose text is another than at the last write, no more often than every 30 seconds (`config/recovery.php`). With nothing unsaved there is no timer.[^workspace]
- A record is written to a file beside the last one and renamed over it.
- It goes when the side has nothing to save any more (saved, undone, read again), when the user answered *Discard* to the last question, and when its tab closes, goes home or shows other files.
- When the loop stops, every side that is neither saved nor discarded is written at once. After an ordinary quit there is none. After Control-C in the terminal, or when the system ends the app, nothing typed is lost.
- When nothing can be written, the comparison's notice says so once, and it is tried again each time.

# On disk

`storage/app/private/recovery` has a folder for each run of the app, which only the user can read. The run holds a lock on a file in it. The system lets go of that however the run ends, so a folder whose lock can be had was left behind, and what a second open app has written is not offered.

A record is a line with a checksum, a line of JSON, and the text in UTF-8, so any editor can get at the text. `aside` holds what could not be read.

# At the next start

1. `Recovery::start()` runs before the window opens. It holds on to what it finds, so no other run offers it too.
2. Home shows how many files there are, and for each comparison the names, the folders and the time, with *Open* and *Discard…*. It shows four at a time.
3. *Open* starts the comparison with the recovered text as unsaved text over the file as it is now. The record becomes that of the tab, and goes when the side is saved.
4. *Discard…* asks once more.
5. What is neither opened nor discarded is offered again by the next run.

| The file now | What happens |
|---|---|
| As it was | The lines it does not have are marked as edited |
| Changed | The notice says so. The side keeps the stamp of the file that was edited, so saving asks before it replaces |
| Gone | The notice says so. Saving makes it again |
| Not readable, or a folder | The text is there all the same |
| Holds the same text already | Nothing is unsaved, and the record goes |

# Decisions

| Decision | Reason |
|---|---|
| Both sides of a comparison are one offer | Two tabs on the same files would write over each other |
| Where the same files are open, the recovered text takes that tab when nothing is unsaved in it, and otherwise the user is taken there with a notice | The same |
| The first write comes 30 seconds after the first edit | A crash loses that much at the most |
| The record is written on the loop, not by a worker | 2.3 ms for 20,000 lines. An answer that comes late could also bring back a record that was removed |
| The record has the text in UTF-8 and names the encoding | The encoding of the file may not hold what was typed |
| The recovered text cannot be undone to the file's | There is no history. *Reload Files* gives the file |
| A side with damaged bytes gets no record | It cannot be edited or saved |
| A side whose text had more than 256 MB when it was read gets none, and the notice says so once | A record is written and read as a whole, which would hold the app up |
| *Discard…* asks, with Cancel as the answer to Return | The text is nowhere else |
| Sketches write no records | They edit files of their own |

# What was measured

On the development Mac on 2026-12-26, 200 writes of one side with 20,000 lines and 1 MB, without a window: 2.3 ms in the middle, 95 % under 2.7 ms, the longest 4.7 ms. Joining the lines is 1.3 ms of it. It grows with the length of the text.

# What was seen

In the app on AppKit:[^runs] a word was typed, its record was there 29 seconds later, and the process was ended with SIGKILL. The next start offered the file, opened it with the word marked as unsaved, and Command-S put it in the file and removed the record. SIGTERM right after typing left a record too. A file that was changed before its text was opened gave the notice, and Command-S asked.

[^domain]: App\Text\Recovery
[^workspace]: RecordKeeper, with KeptText and Recovery beside it
[^runs]: Runs of the app
