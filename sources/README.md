# Static local sources

Plain-text (`.txt`) and PDF (`.pdf`) files placed directly in the directory
configured by `SOURCES_DIR` in `.env` (default: `$BASEDIR/sources`) are
ingestible by the `sources` parser (`SourcesText` in `db/parsehtml.php`;
groupname `localtext`). Each file becomes one document whose title and
`sourcename` are the filename without its extension; its real path is its
`link`. Two files with the same stem (for example `Puke.txt` and `Puke.pdf`)
fail loudly during discovery, because the save managers dedup by `sourcename`
and would otherwise replace the existing source's link and content.

PDF text is extracted at ingestion time with `pdftotext -layout -enc UTF-8`
(poppler-utils, required for PDF sources). Scanned/image-only PDFs with no
extractable text, unreadable files, or a missing `pdftotext` binary fail loudly
rather than silently indexing an empty source.

Before sentence extraction the parser cleans the extracted text:

- strips a leading UTF-8 BOM;
- normalizes CR, CRLF, and `pdftotext` form-feed page breaks to LF;
- resolves `word (sic correction)` annotations to `correction` (for example
  `I ko makoa (sic makou) panee` becomes `I ko makou panee`);
- removes an uncertain `(sic ?)` annotation while keeping the original
  surrounding text.

Sentence extraction also skips front matter and back matter using shared
whole-line markers on `SourcesText` (`$startMarkers` /
`$endMarkers` in `db/parsehtml.php`), initially `ʻŌlelo Hoʻākāka na
Hooulumahiehie` and `Pākuʻina 1: He Moʻokūʻauhau`. Markers match a whole line
(ignoring surrounding whitespace, case-sensitive), so Table of Contents lines
with dot leaders do not trigger a cut (diacritics and case are significant).
If no start marker matches, or an end marker appears before the start, the
parser logs it and passes the full document through unchanged; if only the end
marker is missing, it logs that and keeps everything after the start marker.
Per-document markers can be added later if a document needs different
boundaries. Only indexed sentences are trimmed — HTML and Plain views show the
full document.

Commands:

```bash
php scripts/getList.php --parser=sources
php scripts/save.php --provider=mysql --parser=sources
php scripts/save.php --provider=es --parser=sources --dryrun
```

On the Sources tab, the document's Name links to
`ops/localtext.php?file=...`, which serves `.txt` as `text/plain` and `.pdf`
as inline `application/pdf` so browsers render the original PDF; HTML and
Plain views show the extracted text with line breaks intact.

To support another format, register an extractor implementing
`Noiiolelo\LocalSourceExtractorInterface`, its MIME type, and its extension in
`Noiiolelo\LocalSourceRegistry` (`lib/LocalSourceRegistry.php`); discovery,
extraction, and link serving pick it up automatically.
See [docs/INGESTION.md](../docs/INGESTION.md#ingesting-static-local-text-sources)
for the full ingestion workflow. `sources/*.txt` and `sources/*.pdf` are
git-ignored.
