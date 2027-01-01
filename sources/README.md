# Static text sources

Plain-text (`.txt`) files placed directly in the directory configured by
`SOURCES_DIR` in `.env` (default: `$BASEDIR/sources`) are ingestible by the
`sources` parser (`SourcesText` in `db/parsehtml.php`; groupname `localtext`).
Each file becomes one document whose title and `sourcename` are the filename
without `.txt`.

Before sentence extraction the parser cleans each file:

- strips a leading UTF-8 BOM;
- normalizes CR and CRLF line endings to LF;
- resolves `word (sic correction)` annotations to `correction` (for example
  `I ko makoa (sic makou) panee` becomes `I ko makou panee`);
- removes an uncertain `(sic ?)` annotation while keeping the original
  surrounding text.

Commands:

```bash
php scripts/getList.php --parser=sources
php scripts/save.php --provider=mysql --parser=sources
php scripts/save.php --provider=es --parser=sources --dryrun
```

See [docs/INGESTION.md](../docs/INGESTION.md#ingesting-static-local-text-sources)
for the full ingestion workflow. `sources/*.txt` files are git-ignored.
