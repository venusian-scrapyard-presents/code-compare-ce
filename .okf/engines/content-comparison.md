---
type: Module
title: Content comparison
description: App\Folders\Contents and the gig that runs it — comparing one pair of files by checksum, bytes or rules, and the run that sends the pairs of a selection to the worker pool, reports progress and can be cancelled.
tags: [codecompare, engine, content-compare, gigs]
status: draft
generated: { by: claude/opus-5.6, at: 2026-12-26T00:00:00Z }
sources:
  - id: code
    resource: ../../app/Folders/Contents
    title: App\Folders\Contents
  - id: gig
    resource: ../../app/Gigs/CompareContents.php
    title: App\Gigs\CompareContents
  - id: tests
    resource: ../../tests/Unit/Folders/Contents
    title: Unit tests of the comparison and the run
  - id: feature-test
    resource: ../../tests/Feature/CompareContentsTest.php
    title: A run on the framework's real pool of worker threads
  - id: pools
    resource: ../../vendor/venusian/framework/src/Voyager/IOPools
    title: The framework's event loop, promises and worker pools
---

# What it is

Two things. `FileComparison` compares two files where it is called, and knows nothing of trees or workers. `Run` takes the pairs a selection stands for, has a worker pool compare them, and puts the results on the [tree](folders.md) while the event loop turns.[^code]

# The classes

| Class | For |
|---|---|
| `Method` | `CRC`, `BINARY`, `RULES` |
| `FileComparison` | One pair of files, by one method. `compare()` gives an `Outcome` |
| `FileStamp` | The size and time of a file at one moment, to see later whether it changed |
| `LineCount` | How many lines a file has at most, counted from its bytes a block at a time |
| `Outcome` | A content result, or the reason there is none. Plain data |
| `Fallback` | Why a rules-based comparison went by the bytes. The value is the sentence to show |
| `Run`, `RunState` | One run over a tree, and where it stands |
| `Folders\Runs\Progress` | Pairs and bytes done, the current file, the number of errors |
| `Summary` | Pairs by result and the time taken. As a string, the sentence to show |
| `App\Gigs\CompareContents` | The gig: two paths, the method, the text settings, whether links are followed[^gig] |

A rules-based comparison is `Document::read()` and `Comparison::of()` from the [text engine](text-alignment.md), so a row and the opened pair are judged by the same code.

It goes by the bytes instead, and the outcome's `fallback` says why, in these cases. The first two are looked at in this order before either file is read as text:

| `Fallback` | When |
|---|---|
| `TOO_LARGE` | Either file has more than 512 MB (`textLimit`) |
| `TOO_MANY_LINES` | The two files together have more than 20,000,000 lines (`lineLimit`) |
| `NOT_TEXT` | Either file looks binary to the text engine |
| `NOT_DECODABLE` | Either file holds bytes its encoding cannot give a character, and the text shows no important difference |

# Using it

```php
$run = new Run(
    $tree,
    Method::BINARY,
    $app->get('thread-workers'),
    $app->get('event-loop'),
    fn (mixed ...$pair) => new CompareContents(...$pair),
    $readFolders,           // called when the run has asked the tree for folders
);

$run->onChange(function (array $rows, Progress $progress) {
    // repaint the rows and the folders above them; show $progress->fraction(), ->current, ->remaining(), ->errors
});
$run->onEnd(fn (Summary $summary) => /* show (string) $summary */);

$run->start($selection, includeHidden: false);
$run->foldersRead();        // after each listing given to $tree->arrive()
$run->cancel();
```

- **Reading first.** The run does not list folders. It asks the tree for the selected ones that are not read, calls `$readFolders`, and waits. Whoever answers the tree's `nextReads()` for the view answers these too, and calls `foldersRead()` as listings arrive. The call does nothing when no run is waiting. After `$tree->stop()`, cancel the run as well.
- **Listeners** are called from the loop, never from inside `start()` or `cancel()`. An exception in one comes out of the loop.
- **`onChange`** comes once for each batch, at most every 50 ms, and at once for the first and the last. Its rows are those that got a result and those a worker has just been given. The folders above them have changed too. Under a display filter other than Show All, ask the tree for its visible rows again.
- **`isComparing($row)`** is for the busy mark. The run marks nothing on the tree, so nothing has to be cleaned up after a cancel.
- **`outcome($row)`** gives what this run found for a row: the fallback, or the problem. `failures()` lists the rows without a result, the latest last.
- A run is started once. A second run over the same tree is another `Run`.

# How the gig crosses to a worker

- The pool, `thread-workers`, starts each worker as a thread of the app, with an interpreter of its own (`ext-parallel`). It loads this app's `bootstrap/app.php`, boots the console kernel, and says it is ready. No window is involved.[^pools]
- The gig is handed to the thread serialized, and the `Outcome` comes back serialized. A thread that is done says so on a socket the loop waits on. Both are values and enums only.
- The pool returns a promise. Its callbacks run while the loop turns. An exception in the worker rejects it with a `RemoteException` that has only the class, message and trace, and a worker that ends by itself rejects it with a `DeadWorkerException`. The run counts either as a pair that could not be compared, and the pool starts another worker.
- Workers start when they are first needed and then stay until the loop's `run()` ends or `shutDown()` is called. An idle worker does not keep the loop running. A gig that is under way then is broken off.
- A worker keeps the code it was started with.
- The pool cannot stop a gig. After a cancel, the pairs under way, at most four, are finished by their workers and thrown away. Until then they occupy the pool for any other gig.
- What a callback of a promise throws is kept in the next promise and seen by nobody. This is why the run calls its listeners from a loop timer.

# What was measured

On the development Mac on 2026-12-26, with four workers, which were processes then. The tests assert results, not times.

| Case | CRC | Binary | Rules-based |
|---|---|---|---|
| 3,000 pairs of 100-line files, workers not yet started | 2.1 s | 1.9 s | 3.4 s |
| The same again with the workers up | 0.1 s | 0.1 s | 0.4 s |
| Notifications in that second run | 4 | 4 | 10 |
| One pair of equal 200 MB files | 1.1 s | 0.08 s | 0.08 s |
| One pair of 10 MB, 190,000 lines, 200 of them changed | | | 1.0 s, 202 MB |
| One pair of 49 MB, 907,000 lines, 200 of them changed, before there was a line limit | | | 4.8 s, 892 MB |
| One pair of 6.6 MB, just under the line limit, 100 of 500,000 lines changed | | | 2.3 s, 432 MB |
| One pair of 48 MB, just under both limits, 100 of 500,000 lines changed | | | 2.9 s, 539 MB |

- Starting the workers took nearly two seconds as processes, and dominated a small run. As threads, four started and compared a pair each in 0.07 s on 2027-01-01. `warm()` on the pool starts them ahead of time.
- Blocks of 64 KB: two equal files of 400 MB take 0.21 s in blocks of 4 KB, 0.14 s in 64 KB, and 0.13 s in 256 KB or more.
- **Memory does not go by the size of the files.** The rows above with MB were measured on 2026-12-26, when a worker held every line. Since 2027-01-01 it holds some of them, and two files of 161 MB take 160 MB in the standard mode: see [text alignment](text-alignment.md). The limits are there for the time.
- **A worker that does run out of memory is never heard of again**: seen on 2027-01-01 with the limit set to 96 MB. The framework's pool does not notice that the gig was broken off, so the pair stays under way and its worker is lost until the app is started again. Stop ends the run all the same. The aligner therefore stops by itself before that.
- Counting the lines of a 48 MB file takes 15 ms.
- Lines that repeat are slow to align: 500,000 equal lines a side, 100 of them changed, take 11 s, and of 500,000 empty lines half are done after 45 s.

# Decisions

| Decision | Reason |
|---|---|
| The run is handed a closure that makes the gig | `App\Gigs` is a layer above the domain, and a lower layer imports no higher one |
| The run is handed the framework's `Loop` as well as its `WorkerPool` | Batches need a moment to be delivered at, and a held result must not wait for the next pair to end. It is a one-shot timer that exists only while something is held |
| The number at once is an argument, four by default | The framework does not tell how many cores there are. Its own pool is limited to four workers in `config/io-pools.php`, and more pairs than workers wait in the pool's queue |
| Rows are recorded on the tree when a batch is delivered, not as each result arrives | What the tree says, what the progress says and what was last painted are then the same |
| A cancel records the results that had already arrived | Pairs already finished keep their results |
| A pair that changed while it was compared is recorded as not compared | An earlier result on the row belongs to files that are gone |
| A result the tree refuses, because the row holds another pair by then or has left, also counts as "changed while comparing" | It is what happened, and a pair must not vanish from the count |
| Those pairs are in the error count, with their own message | They have no result, and the user has to be told which. Every pair is then in exactly one group of the summary |
| A waiting row is compared with the pair it holds when its turn comes. One that has left the tree, or lost a file, is passed over without an error | It is the pair the user sees. Rows with nothing to compare are skipped and are not errors |
| The bytes of a pair are both sides, as listed when comparing began. When all sizes are 0, pairs are counted | The total must not move. Nought of nought is no measure |
| The summary leaves out *unimportant* for CRC and binary, and always gives same, different and errors | "Leave out groups that do not apply", with "0 errors" in its own example. A cancelled run says "12 of 128 compared" |
| Files of unequal size skip the byte comparison under rules-based and go straight to the text | They cannot be binary same |
| Lines are limited as well as bytes, over both files together | The time goes by lines, and a pair under way cannot be stopped |
| Lines are counted from the bytes 0x0A and 0x0D, with a 0x0D directly before a 0x0A as one, and one more for the last line of each file | It needs no decoding and no whole file in memory. It is never lower than the lines the text engine makes: outside UTF-16 those bytes stand only for line endings, and in UTF-16 a zero lies between the bytes of two endings, so two are never taken for one |
| The count may be higher | In UTF-16 a CR LF counts as two, and so does a character with one of the bytes in it; a CR CR LF counts as two in any encoding. UTF-16 files with Windows endings therefore reach the limit at half as many lines, which errs on the safe side |
| The size is looked at before the lines, and the lines before whether the file is text | The size is known without reading, and whether a file is text is only known once it has been read as text. The result is binary differences each time; only the reason differs |
| When either file is not text, the pair is compared by bytes | One of them cannot be aligned |
| When a file holds bytes its encoding cannot give a character, only an important difference is believed; anything less becomes binary differences, and says so | Every such byte is read as U+FFFD, so two files that differ there look the same as text. Calling them a match is the error a comparison must not make |
| A file that ends before its size says, with its size and time unchanged, could not be read to its end | An early end is how some read errors look. It must not become a match |
| A link is followed only when the folder comparison follows links | The row then stands for a file |
| A file changed within the same second to the same size is not noticed | Size and time are what is checked, and PHP gives whole seconds |
| Two runs that share a pair: the result that arrives last stands | Letting the later request win needs the runs to know of each other |
| No pausing | It would also have to say what happens to reading and to the elapsed time |

# Tests

`tests/Unit/Folders/Contents`: `FileComparisonTest` on real files, `LineCountTest` against the text engine in every encoding it reads, `RunTest` with `HeldPool`, which ends each gig when the test says so, and `TurnedLoop`, the framework's loop turned one turn at a time.[^tests] `tests/Feature/CompareContentsTest.php` boots the app and runs a small tree through the real pool of worker threads.[^feature-test]

[^code]: App\Folders\Contents
[^gig]: App\Gigs\CompareContents
[^tests]: Unit tests of the comparison and the run
[^feature-test]: A run on the framework's real pool of worker threads
[^pools]: The framework's event loop, promises and worker pools
