# NexBook Documents & Notes

NexBook includes a tenant-isolated documents workspace for working notes, meeting minutes, business letters, policies, checklists and other everyday writing.

## Capabilities in this backend milestone

- Create, list, search, view, update and soft-delete documents.
- Store Markdown or plain-text content.
- Organise notes with tags and favourites.
- Automatically create an immutable revision whenever saved content changes.
- Browse revision history and restore an earlier revision without destroying newer history.
- Export notes as plain text (.txt), Markdown (.md), or Word-compatible Rich Text Format (.rtf), which can be opened and edited in Microsoft Word and many other word processors.
- Keep documents scoped to the active organisation on every read, update, delete, revision and export operation.

## API

All routes require authentication, verified email and an active organisation.

| Method | Endpoint | Purpose |
|---|---|---|
| GET | /nexbook/documents | List, search and filter favourites |
| POST | /nexbook/documents | Create a document |
| GET | /nexbook/documents/{id} | Read a document |
| PUT | /nexbook/documents/{id} | Save edits |
| DELETE | /nexbook/documents/{id} | Soft-delete |
| GET | /nexbook/documents/{id}/revisions | List revision history |
| POST | /nexbook/documents/{id}/revisions/{revision}/restore | Restore a revision |
| GET | /nexbook/documents/{id}/export?format=txt | Export plain text |
| GET | /nexbook/documents/{id}/export?format=md | Export Markdown |
| GET | /nexbook/documents/{id}/export?format=rtf | Export Word-compatible RTF |

Create and save requests accept title, content, format (markdown or plain), optional tags, and optional is_favorite. Content is limited to 1 MB per document.

## Editor product direction

The client interface should provide a distraction-free page editor with formatting toolbar, headings, lists, tables, undo/redo, autosave status, keyboard shortcuts, document search, tags, favourites, revision history, print and export actions. Autosave should debounce edits and show a clear saved/unsaved/error state. Use plain text or Markdown as the safe canonical content format; do not render untrusted HTML directly.

## File format note

RTF is a Microsoft Word-compatible editable document format, not a native .docx file. Native .docx import/export can be added as a separate compatibility milestone with dedicated parsing and security checks.
