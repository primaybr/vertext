# Media Module

The Media module (`slug: media`) provides a file upload library with automatic image resizing and thumbnail generation, a browsable grid interface, bulk delete, and a reusable media picker modal for use in other modules.

## Features

- Drag-and-drop and click-to-upload file uploads
- **Image resizing on upload** - originals wider than 1920 px are downscaled in-place; `resized` flag stored in DB
- **400×400 thumbnail generation** - cover-crop thumbnail (`thumb_` prefix) created for every uploaded image; used in grid and picker for fast loading
- **Medium size for phones and lists** - images wider than 800 px also get an 800 px version (`medium_` prefix); browsers choose between the two through `srcset`
- **Bulk thumbnail regeneration** - "Regenerate Thumbnails" button processes up to 50 existing files per click; a badge shows how many are missing
- **Bulk delete** - select multiple files in the grid and delete them in a single confirmed action
- Grid browser with pagination (24 files per page)
- Image dimension storage (width, height)
- Alt text and caption metadata editing
- Organized storage by year/month (`Public/uploads/YYYY/MM/`)
- PHP execution blocked in upload directory via `.htaccess`
- Reusable media picker modal (`vtx-media-picker`) for selecting images in other modules

## Installation

Go to **Admin → Modules** and click **Install** next to Media. Creates the `media_files` table and seeds 4 permissions.

## Database Table

**`media_files`**:

| Column | Type | Description |
|--------|------|-------------|
| `id` | BIGSERIAL | Primary key |
| `filename` | VARCHAR | Stored filename (randomized) |
| `original_name` | VARCHAR | Original upload filename |
| `path` | VARCHAR | Relative path to file |
| `url` | VARCHAR | Public URL |
| `mime_type` | VARCHAR | Detected MIME type |
| `size` | INTEGER | File size in bytes |
| `width` | INTEGER | Image width (null for non-images) |
| `height` | INTEGER | Image height (null for non-images) |
| `thumbnail_path` | VARCHAR(500) | Absolute path to 400×400 thumbnail file (null if not yet generated) |
| `medium_path` | VARCHAR(500) | Medium size, or the original when that is small enough. Null while a background job has not got to it yet |
| `resized` | BOOLEAN | `true` if original was downscaled on upload |
| `alt` | TEXT | Alt text |
| `caption` | TEXT | Caption |
| `uploaded_by` | UUID | FK → users.id |
| `created_at` | TIMESTAMP | Upload time |
| `updated_at` | TIMESTAMP | Last metadata edit |

## Admin Routes

| Method | Path | Description |
|--------|------|-------------|
| GET | `/admin/media` | Media grid |
| POST | `/admin/media/upload` | Upload a file (AJAX) |
| GET | `/admin/media/{id}/edit-form` | Edit metadata form (AJAX modal) |
| POST | `/admin/media/{id}/update` | Save metadata |
| POST | `/admin/media/{id}/delete` | Delete file + record |
| GET | `/admin/media/picker` | Media picker modal (used by vtx-media-picker) |
| POST | `/admin/media/regen-thumbnails` | Bulk-generate missing thumbnails (up to 50 per call) |
| POST | `/admin/media/bulk` | Bulk delete selected files |

## Permissions

| Permission slug | Description |
|----------------|-------------|
| `media.view` | Browse the media library |
| `media.upload` | Upload new files |
| `media.edit` | Edit alt text and caption |
| `media.delete` | Delete files (includes bulk delete) |

## Bulk Delete

Select one or more media cards by clicking their checkboxes (shown when you have `media.delete`). A bulk action bar slides in at the bottom of the grid:

- **Select All** - toggles all visible cards
- **Selection count** - shows how many files are selected
- **Delete Selected** - opens a confirm dialog, then POSTs to `/admin/media/bulk`

Before deleting, the dialog names the posts, pages, albums, events, newsletters, products, categories and theme settings
that still use the files. A module names its own places under `media_usage` in `module.json`, see
[Module System](module-system.md#search-sitemap-and-media-usage). This is a warning, not a block: media files do not go to the trash, so deleting is final.

The server deletes the physical file and its other sizes from disk before removing the database row. Deletion is logged to the audit trail.

## Upload Security

- MIME type validated via `finfo` - not just extension
- Extension validated against a configurable allowlist
- Uploaded files stored as `timestamp_hexrandom.ext` to prevent predictable paths
- Files organized under `Public/uploads/YYYY/MM/`
- `.htaccess` in the upload directory blocks direct PHP execution:
  ```apache
  php_flag engine off
  Options -ExecCGI
  AddType text/plain .php .php3 .phtml
  ```

## Using the Media Picker in a Module

Add a media picker field to any module form:

```html
<!-- Hidden input to store selected media ID -->
<input type="hidden" name="featured_image_id" id="featured-image-id" value="{{ $post->featured_image_id ?? '' }}">

<!-- Preview of the currently selected image -->
<div id="featured-image-preview">
    <?php if (!empty($post->featured_image_url)): ?>
        <img src="{{ $post->featured_image_url }}" style="max-width: 200px;">
    <?php endif; ?>
</div>

<!-- The picker component -->
<div
    data-component="vtx-media-picker"
    data-target="#featured-image-id"
    data-preview="#featured-image-preview"
    data-url="/admin/media/picker"
>
    <button type="button" class="btn btn-secondary">Choose Image</button>
    <button type="button" class="btn btn-outline-danger" data-clear>Remove</button>
</div>
```

The `vtx-media-picker` JS component opens the picker modal, lets the user browse/upload, and on selection sets the hidden input value and updates the preview.

## Sizes and srcset

`App\Modules\Media\Support\Images` creates the sizes and tells you about them. For images you know by address, such as a
featured image, ask for all of them at once and print the result where there is one:

```php
$srcsets = ModuleLoader::isEnabled('media') ? Images::srcsets(array_column($items, 'image_url')) : [];
```

```html
<img src="<?= htmlspecialchars($item['image_url']) ?>" alt=""
  <?php if (isset($srcsets[$item['image_url']])): ?>srcset="<?= htmlspecialchars($srcsets[$item['image_url']]) ?>" sizes="(max-width: 740px) 100vw, 740px"<?php endif; ?>>
```

For rows of `media_files`, `MediaPickerUrlResolver::resolve()` returns `url`, `medium_url` and `thumbnail_url`; a size
that does not exist has the address of the original.

Images that were there before version 0.1.1 get their medium size from the background job `media.medium`, 20 at a time.
Applying the module update starts it.

## Views

Admin views are deployed to `App/Views/modules/media/admin/media/`:

```
admin/media/
├── index.php         - Grid browser with upload zone and bulk action bar
├── picker.php        - Modal picker interface (loaded in iframe/ajax)
└── _edit_form.php    - Metadata edit form (alt text, caption)
```

## Linking Media in Your Module

After the user selects a media item, store the `media_files.id`. To display the image, join with `media_files`:

```php
$post = $this->db
    ->table('posts')
    ->select(['posts.*', 'mf.url AS featured_image_url', 'mf.alt AS featured_image_alt'])
    ->join('media_files mf', 'posts.featured_image_id = mf.id', 'LEFT')
    ->where('posts.id', $id)
    ->first();
```


---

## What's new in v0.0.4 (Vertext 0.0.8)

- **Folders** - organize the library into flat folders (`media_folders`). The library shows
  folder chips with counts plus an Unfiled view; create/rename/delete folders inline (deleting
  a folder keeps its files and marks them Unfiled). Uploads land in the currently open folder,
  the bulk bar gains "Move to...", and the media picker modal gets a folder filter.
- **Browser image editor** - the pencil-sliders button on any JPG/PNG/WebP opens an editor with
  drag-to-crop, rotate left/right, and flip H/V on a live canvas preview. "Save as Copy" adds a
  new library item (same folder); "Overwrite Original" replaces the file and regenerates its
  thumbnail. The server re-applies the operations with GD - the canvas is only a preview.
