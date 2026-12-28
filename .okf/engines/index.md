# Engines

What is built of the app's domain: plain classes with no window and no toolkit.

* [Folder engine](folders.md) - `App\Folders`: listing, pairing, quick tests, status, the tree and its visible rows, filters, sorting, selection.
* [Text documents and lines](text-documents.md) - `App\Text`: reading a file into lines and writing it back byte for byte, which characters are important, comparing two lines, and what alignment asks of a line.
* [Text alignment](text-alignment.md) - `App\Text\Alignment` and `Comparison`: the four alignment modes, closeness, the rows of a comparison, and the differences inside one row.
* [Text editing, merging and saving](text-editing.md) - `App\Text\Editing` and `App\Text\Saving`: typing, deleting, copying across, undo and redo, aligning again and saving, as one object the text view holds.
* [Content comparison](content-comparison.md) - `App\Folders\Contents` and `App\Gigs\CompareContents`: comparing one pair by CRC, bytes or the rules; the run that queues pairs on the worker pool, reports progress and cancels.
