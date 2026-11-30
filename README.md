Bulk Export (module for Omeka S)
================================

> __New versions of this module and support for Omeka S version 3.0 and above
> are available on [GitLab], which seems to respect users and privacy better
> than the previous repository.__

[Bulk Export] is a generic export module for [Omeka S] that provides common
output formats (json, xml, spreadsheet, text), both for admin, public and api
sides. It is easily extensible by other modules.

Just add an extension to the resource browse, resource show pages or api pages,
for example `/admin/item.ods`, `/s/fr/151.odt`, `/api/items.tsv`, or `/api-local/item/151.table.json`
(integration of the old feature from module [Api Info]).

For complex requests, numerous resources, or slow output, for example the `geojson`
that requires calls to remote https://geonames.org, you can use a specific page
in the admin board.

All outputs can be configured in admin settings and in site settings.

The list of available output can be added to resource browse view and in
resource show view via a resource page block or via an event.

Internally, it allows to manage output formats, that are responsible for
exporting metadata into a file, a stream or as a string.

The files of the media can be downloaded as a zip too, for example to allow
registered users to get the files of a search result.

You may use module [Bibliography] to add old bibliographic formats (`bibtex`,
`csl`, `ris`).


Installation
------------

See general end user documentation for [installing a module].

This module requires the modules [Common] and [Log], that should be installed
first, and php 8.2 or later. The php extensions `dom`, `xml`, `xmlreader` and
`zip` are required for the exports to zip and office formats (ods, odt, xlsx);
a warning is displayed during installation when they are missing.

For Omeka S v3, the module [Blocks Disposition] can be used to add it in the
public sites. This is useless for Omeka S v4.

* From the zip

Download the last release [BulkExport.zip] from the list of releases, and
uncompress it in the `modules` directory.

* From the source and for development

If the module was installed from the source, rename the name of the folder of
the module to `BulkExport`, go to the root of the module, and run:

```sh
composer install --no-dev
```

* For test

The module includes a comprehensive test suite with unit and functional tests.
Run them from the root of Omeka:

```sh
vendor/bin/phpunit -c modules/BulkExport/phpunit.xml --testdox
```


Quick start
-----------

### Automatic list of available outputs

The list of available outputs is added automatically in the admin resource
browse pages and in the resource show pages. The list of exporters is
configurable in the settings.

In the public sites, use the resource page block "Bulk Export" with the themes
that support resource page blocks (Omeka S v4). For old themes, select the pages
where to display the list in the site settings, group "Old themes": item, media
and item set show and browse pages. By default, the list is displayed only on
the item browse page.

The resources of the module Digital Object can be exported too, via the
resource page block and the view helper, and their files are managed like the
media ones.

### View helper

The view helper `$this->bulkExport($resourcesOrIdsOrQuery, $options)` can be
used anywhere else.

### Manual creation of export urls

The export is available directly as `/s/my-site/item/{id}.ods`, or any other
extension (`csv`, `tsv`, `ods`, `json`, `jsonld`, `geojson`, `list.txt`, `txt`,
`odt`, `zip`), or the one of other modules, in particular [Bibliography]. This feature
is compatible with the module [Clean Url].

The export is available through the api endpoint too at `/api/items/{id}.ods`
(or any other extension).

It is available with the module [Api Info] too (deprecated) at `/api/infos/items/{id}.ods`.

Routes can be create manually or with the routes of the module: `site/resource-output`,
`site/resource-output-id`, `admin/resource-output`, `admin/resource-output-id`,
`api/default/output`.

### Heavy export

The limit to the number of resources to output in a single call is specified in
the settings. To output more resources or for complex or slow formats, you need
to use the bulk export process, that will create the output in a file via a
background job: just config a writer for default params, then use it and process
the export.

The files are stored in the directory `files/bulk_export`, protected against
direct web access by a `.htaccess` (Apache only: with Nginx, deny it in the
server configuration). They are downloaded from the admin board, via the list
of exports or at `/admin/bulk-export/export/{id}/download`.

The bulk export can zip the files too (original, thumbnails or assets), in
`files/bulk_export/export_{export id}_{format}_0001.zip`, downloaded at
`/admin/bulk-export/export/{id}/download?zip={format}`. The names of the files
in the zip can be the storage names (default), or grouped by item: a folder by
item with the media ids (`original/{item id}/{media id}.jpg`), or the item id as
prefix (`original/{item id}_{media id}.jpg`). The asset of an item is named
`asset`.

### Zip of files in public sites

The files of the media can be downloaded as a zip directly, like the other
formats, for example `/s/my-site/item.zip?fulltext_search=xxx`, `/s/my-site/item/151.zip`
or with the facets of the module [Advanced Search]. To display it, check "zip"
in the list of formatters of the site settings.

The settings are available in the main settings and in the site settings:

| Setting                        | Default       | Description                                                          |
|--------------------------------|---------------|----------------------------------------------------------------------|
| `bulkexport_zip_require_login` | true          | Restrict to authenticated users, for example guest users             |
| `bulkexport_zip_files`         | `original`    | Original or thumbnail type (`large`, `medium`, `square`)             |
| `bulkexport_zip_media_types`   | (all)         | Media types (`image/jpeg`), groups (`image/*`) or extensions (`glb`) |
| `bulkexport_zip_limit`         | 100           | Maximum number of files by zip                                       |
| `bulkexport_zip_max_size`      | 500           | Maximum total size of files by zip, in MB                            |
| `bulkexport_zip_files_naming`  | `item_folder` | Names of the files in the zip (see above)                            |

When the login is required, anonymous visitors don't see the link and get an
error 403. When a limit is reached, the user is redirected to the previous page
with a message inviting to refine the search. The private media and the files
restricted by the module [Access] are skipped.

The zip is streamed while it is built, like in the module [Zip Download],
without temporary file, so the download starts immediately, whatever the size of
the files, and the time limit of php is lifted. The files are compressed, except
the formats that are already compressed (jpeg, png, pdf, audio, video,
archives…), that are stored as is. The limits are useful to keep reasonable
downloads. The files should be stored locally.

### Properties of media

The properties of the media can be exported with their item: select "All used
properties" in the group "Media" of the metadata. Each property used by the
media of the exported items is output in a column `o:media/{term}`, for example
`o:media/dcterms:description`, with the values of all the media of the item. A
specific property can be set too, for example `o:media/dcterms:rights`.

To output the values of the item and of its media in the same column, merge them
with the field labels (see below):

```
Title = dcterms:title o:media/dcterms:title
```

### Size filter of properties

To avoid too large or too small cells, the properties can be filtered by the
length of their values, in the settings, the site settings and the config of
each exporter: "Size filter to include" and "Size filter to exclude", for
example all used properties less than 500, 1000 or 5000 characters.

### Persistent identifiers

When the module [Persistent Identifiers] is enabled, the persistent identifier
(ark, doi…) of items can be exported with the field `o:pid` ("Persistent
identifier" in the list of metadata). It is part of the default fields of the
items.

### Linked resources

The resources that link to the exported resource (the "Linked resources" of the
resource page, or `@reverse` in json-ld) can be exported with the fields
`@reverse/o:id`, `@reverse/dcterms:identifier` and `@reverse/dcterms:title`.
Each linking resource is output once, even if it links via many properties.
Only the resources visible by the user who runs the export are output.


Advanced spreadsheet options
----------------------------

### Custom field labels and field merging (format_fields_labels)

You can customize column headers and merge multiple fields into a single column
using the `format_fields_labels` option. This is useful for:

- Renaming columns with custom labels
- Merging multiple properties into a single column
- Controlling the order of columns in the output

Format: one line per definition, with `Label = field1 field2 ...`

Example:
```
Identifier = dcterms:identifier o:id
Title = dcterms:title dcterms:alternative
```

This will create:
- An "Identifier" column containing values from both `dcterms:identifier` and `o:id`
- A "Title" column containing values from both `dcterms:title` and `dcterms:alternative`

Fields listed in format_fields_labels appear first in the output, in their
specified order. Other fields are appended after.

### Multiple shapers per metadata (metadata_shapers)

A single metadata field can have multiple shapers applied, each creating its own
column in the output. This is useful when you need the same data transformed in
different ways.

Format: Each entry specifies a metadata field and a shaper to apply.

Example: If you configure `dcterms:title` with both "Uppercase" and "Lowercase"
shapers, the output will contain:
- `dcterms:title` - original value
- `dcterms:title [Uppercase]` - uppercase transformation
- `dcterms:title [Lowercase]` - lowercase transformation

### One value per column (value_per_column)

When enabled, each value of a multi-valued property gets its own column instead
of being joined with a separator. The module pre-scans all resources to
determine the maximum number of values for each property.

Example: An item with 3 subjects will produce 3 columns, all named `dcterms:subject`:

| dcterms:subject | dcterms:subject | dcterms:subject |
|-----------------|-----------------|-----------------|
| Subject 1       | Subject 2       | Subject 3       |

For items with fewer values, the extra columns are left empty.

### Column metadata (column_metadata)

You can include language, datatype, and/or visibility in column headers using
the `column_metadata` option. Available options:

- `language`: Add language tag to header (e.g., `dcterms:subject @fr`)
- `datatype`: Add datatype to header (e.g., `dcterms:subject ^^uri`)
- `visibility`: Add visibility indicator for private values (e.g., `dcterms:subject [private]`)

This option works in two modes:

**With value_per_column enabled**: Creates separate columns for each value
within each metadata group.

Example with `column_metadata: ['language']` and `value_per_column: true`:

| dcterms:subject @fr | dcterms:subject @fr | dcterms:subject @en |
|---------------------|---------------------|---------------------|
| Sujet 1             | Sujet 2             | English subject     |

**Without value_per_column**: Creates one column per metadata group, with values
joined by the separator.

Example with `column_metadata: ['language']` and `value_per_column: false`:

| dcterms:subject @fr      | dcterms:subject @en              |
|--------------------------|----------------------------------|
| Sujet 1 \| Sujet 2       | English subject \| Another one   |

This is useful when you want to keep all French subjects in one column, all
English subjects in another, etc.


Notes
-----

- The size filter options (`metadata_size`/`metadata_exclude_size`) use `CHAR_LENGTH()` on the
  `value` LONGTEXT column without an index. On very large databases (millions
  of values), the first query may be slow while the database buffer pool is
  cold. To ensure the buffer pool survives restarts, enable `innodb_buffer_pool_dump_at_shutdown`
  and `innodb_buffer_pool_load_at_startup` in MariaDB/MySQL. In practice,
  queries are always scoped by resource ids, so the full table is never scanned.

- To convert an export with linked resource exported as url + label into linked
  resources importable, you need to apply this formula in LibreOffice Calc:
  `=REGEX($Export.B2; "(http:/api/items/)(\d+)([^|\n]*)"; "$2"; "g")`
  (to be adapted to your output).


TODO
----

- [x] For spreadsheet, add an option to set headers with the datatype and the language (so multiple headers for the same property).
- [x] Rights on exports.
- [x] Deletion of old exports.
- [x] Factorized writers into formatters
- [ ] Extract duplicated mapping methods (`mapResourceTypeToEntity`, etc.) into `ResourceTypeMappingTrait`
- [ ] Integrate the new feature api output for Omeka S v4.1.
- [ ] Integrate with module [Mapper] for custom export mappings.
- [ ] Enable real-time output for any size.
- [ ] Optimize pre-scan phase for `value_per_column` mode with database-level aggregation (SQL COUNT/GROUP BY) instead of PHP loops.
- [ ] Add progress callbacks for real-time export status updates.
- [ ] Consider async export with Server-Sent Events or WebSocket notifications.
- [ ] Simplify exporter configuration (preset templates).
- [ ] Export preview.
- [ ] For large databases, reconsider a pre-computed value length cache as in version 3.4.39, but with a php trigger (long process with `CHAR_LENGTH()` on LONGTEXT when the buffer pool is cold).
- [ ] Improve progress display during background exports (percentage, end).
- [ ] The browse view may be like the Menu view (all edits in one page).
- [ ] Add drag-and-drop column ordering for spreadsheet exports.
- [ ] Export history with re-run capability.
- [ ] One-click re-export with same settings.
- [ ] For api, allow to pass settings like in module [Api Info].
- [ ] Use request header "Accept" like .extension.
- [ ] Select resources like in the module ebook.


Warning
-------

Use it at your own risk.

It’s always recommended to backup your files and your databases and to check
your archives regularly so you can roll back if needed.

```sh
# database dump example
mysqldump -u omeka -p omeka | gzip > "omeka.$(date +%Y%m%d_%H%M%S).sql.gz"
```


Troubleshooting
---------------

See online issues on the [module issues] page on GitLab.


License
-------

This module is published under the [CeCILL v2.1] license, compatible with
[GNU/GPL] and approved by [FSF] and [OSI].

This software is governed by the CeCILL license under French law and abiding by
the rules of distribution of free software. You can use, modify and/ or
redistribute the software under the terms of the CeCILL license as circulated by
CEA, CNRS and INRIA at the following URL "http://www.cecill.info".

As a counterpart to the access to the source code and rights to copy, modify and
redistribute granted by the license, users are provided only with a limited
warranty and the software’s author, the holder of the economic rights, and the
successive licensors have only limited liability.

In this respect, the user’s attention is drawn to the risks associated with
loading, using, modifying and/or developing or reproducing the software by the
user in light of its specific status of free software, that may mean that it is
complicated to manipulate, and that also therefore means that it is reserved for
developers and experienced professionals having in-depth computer knowledge.
Users are therefore encouraged to load and test the software’s suitability as
regards their requirements in conditions enabling the security of their systems
and/or data to be ensured and, more generally, to use and operate it in the same
conditions as regards security.

The fact that you are presently reading this means that you have had knowledge
of the CeCILL license and that you accept its terms.


Copyright
---------

* Copyright BibLibre, 2016-2017
* Copyright Daniel Berthereau, 2019-2026 (see [Daniel-KM] on GitLab)

This module was initially inspired by the [Omeka Classic] [Export plugin], built
by [Biblibre], but rewritten on another design pattern. The management of the
zips was done for the [University of Durham].


[Bulk Export]: https://gitlab.com/Daniel-KM/Omeka-S-module-BulkExport
[Omeka S]: https://omeka.org/s
[Bibliography]: https://gitlab.com/Daniel-KM/Omeka-S-module-Bibliography
[Blocks Disposition]: https://gitlab.com/Daniel-KM/Omeka-S-module-BlocksDisposition
[Access]: https://gitlab.com/Daniel-KM/Omeka-S-module-Access
[Advanced Search]: https://gitlab.com/Daniel-KM/Omeka-S-module-AdvancedSearch
[Clean Url]: https://gitlab.com/Daniel-KM/Omeka-S-module-CleanUrl
[Zip Download]: https://gitlab.com/Daniel-KM/Omeka-S-module-ZipDownload
[Common]: https://gitlab.com/Daniel-KM/Omeka-S-module-Common
[Log]: https://gitlab.com/Daniel-KM/Omeka-S-module-Log
[BulkExport.zip]: https://gitlab.com/Daniel-KM/Omeka-S-module-BulkExport/releases
[installing a module]: https://omeka.org/s/docs/user-manual/modules/#installing-modules
[Api Info]: https://gitlab.com/Daniel-KM/Omeka-S-module/ApiInfo
[Mapper]: https://gitlab.com/Daniel-KM/Omeka-S-module-Mapper
[Persistent Identifiers]: https://github.com/omeka-s-modules/PersistentIdentifiers
[module issues]: https://gitlab.com/Daniel-KM/Omeka-S-module-BulkExport/-/work_items
[CeCILL v2.1]: https://www.cecill.info/licences/Licence_CeCILL_V2.1-en.html
[GNU/GPL]: https://www.gnu.org/licenses/gpl-3.0.html
[FSF]: https://www.fsf.org
[OSI]: http://opensource.org
[Omeka Classic]: https://omeka.org/classic
[Export plugin]: https://github.com/BibLibre/Omeka-plugin-Import
[BibLibre]: https://github.com/BibLibre
[GitLab]: https://gitlab.com/Daniel-KM
[University of Durham]: https://www.durham.ac.uk
[Daniel-KM]: https://gitlab.com/Daniel-KM "Daniel Berthereau"
