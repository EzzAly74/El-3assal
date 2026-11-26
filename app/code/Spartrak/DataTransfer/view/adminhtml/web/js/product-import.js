/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 *
 * Excel Product Import page: drop a sheet and/or photos, upload each file on
 * its own, preview, apply.
 *
 * - One request per file, a few at a time, each retried on a network or
 *   server failure: no upload limit caps a batch, and one bad connection
 *   costs one photo, not the batch.
 * - Every name, message and value is set with textContent — nothing the
 *   server or a file name says is ever parsed as HTML.
 * - Plain DOM, no library; the long lists render a page at a time.
 */
define(['mage/translate', 'Spartrak_DataTransfer/js/zip-entries'], function ($t, zipEntries) {
    'use strict';

    /** Browsers open 6 connections per host; leave room for the admin's own requests. */
    var PARALLEL = 4;
    var MAX_ATTEMPTS = 3;
    var PAGE = 100;
    var THUMB = 48;

    function format(text) {
        var args = Array.prototype.slice.call(arguments, 1);

        return text.replace(/%(\d+)/g, function (match, n) {
            return args[n - 1] !== undefined ? String(args[n - 1]) : match;
        });
    }

    function extensionOf(name) {
        var dot = name.lastIndexOf('.');

        return dot < 0 ? '' : name.slice(dot + 1).toLowerCase();
    }

    function el(tag, className, text) {
        var node = document.createElement(tag);

        if (className) {
            node.className = className;
        }

        if (text !== undefined) {
            node.textContent = text;
        }

        return node;
    }

    return function (config, root) {
        var $ = function (role) {
            return root.querySelector('[data-role="' + role + '"]');
        };
        var ui = {
            drop: $('drop'),
            files: $('files'),
            folder: $('folder'),
            status: $('status'),
            progress: $('progress'),
            problems: $('problems'),
            photos: $('photos'),
            photosSummary: $('photos-summary'),
            photoList: $('photo-list'),
            check: $('check'),
            applyForm: $('apply-form'),
            apply: $('apply'),
            preview: $('preview'),
            summary: $('summary'),
            errors: $('errors'),
            changes: $('changes'),
            changeRows: $('change-rows'),
            more: $('more')
        };
        var photoExtensions = config.photoExtensions;
        var queue = [];
        var active = 0;
        var total = 0;
        var done = 0;
        var sheetName = null;
        var pendingZips = 0;
        /** lower-cased name => {name, url} for every photo the server accepted */
        var photos = {};
        var pendingChanges = [];

        function setStatus(text) {
            ui.status.textContent = text;
        }

        function problem(text) {
            ui.problems.appendChild(el('li', 'message message-error', text));
        }

        function invalidatePreview() {
            ui.preview.hidden = true;
            ui.apply.disabled = true;
            ui.check.disabled = active > 0 || queue.length > 0 || pendingZips > 0 || (sheetName === null && Object.keys(photos).length === 0);
        }

        function post(url, fields) {
            var body = new FormData();

            body.append('form_key', config.formKey);
            body.append('batch', config.batch);
            body.append('isAjax', 'true');
            Object.keys(fields).forEach(function (key) {
                body.append(key, fields[key]);
            });

            return fetch(url, {method: 'POST', body: body, credentials: 'same-origin'}).then(function (response) {
                var type = response.headers.get('Content-Type') || '';

                if (type.indexOf('json') < 0) {
                    // The login page, when the admin session has run out.
                    return {ok: false, retry: false, error: $t('Your admin session has expired. Sign in again, then reload this page.')};
                }

                return response.json().then(function (data) {
                    data.retry = response.status >= 500;

                    return data;
                });
            }, function () {
                return {ok: false, retry: true, error: $t('The connection failed.')};
            });
        }

        function renderPhotos() {
            var names = Object.keys(photos).sort();

            ui.photos.hidden = names.length === 0;
            ui.photosSummary.textContent = format($t('%1 photos ready'), names.length);

            // Built only while open: a few thousand rows cost nothing until looked at.
            ui.photoList.textContent = '';

            if (!ui.photos.open) {
                return;
            }

            names.forEach(function (key) {
                var item = el('li', 'spartrak-import__photo');
                var img = el('img', 'spartrak-import__thumb');
                var remove = el('button', 'action-default', $t('Remove'));

                img.src = photos[key].url;
                img.width = THUMB;
                img.height = THUMB;
                img.alt = '';
                img.loading = 'lazy';
                img.decoding = 'async';
                remove.type = 'button';
                remove.addEventListener('click', function () {
                    remove.disabled = true;
                    post(config.removeUrl, {name: photos[key].name}).then(function (result) {
                        if (!result.ok) {
                            remove.disabled = false;
                            problem(result.error);

                            return;
                        }

                        URL.revokeObjectURL(photos[key].url);
                        delete photos[key];
                        renderPhotos();
                        invalidatePreview();
                    });
                });

                item.appendChild(img);
                item.appendChild(el('span', '', photos[key].name));
                item.appendChild(remove);
                ui.photoList.appendChild(item);
            });
        }

        function updateProgress() {
            ui.progress.hidden = total === 0;
            ui.progress.max = Math.max(total, 1);
            ui.progress.value = done;
            setStatus(active > 0 || queue.length > 0
                ? format($t('Uploading: %1 of %2 files done.'), done, total)
                : format($t('%1 files uploaded. Press Check to see what will change.'), done));
        }

        function uploadOne(job) {
            active++;

            post(config.uploadUrl, {kind: job.kind, file: job.file}).then(function (result) {
                active--;

                if (!result.ok && result.retry && job.attempt < MAX_ATTEMPTS) {
                    job.attempt++;
                    queue.push(job);
                } else {
                    done++;

                    if (!result.ok) {
                        problem(format('%1: %2', job.file.name, result.error));
                    } else if (job.kind === 'sheet') {
                        sheetName = result.name;
                    } else {
                        var key = result.name.toLowerCase();

                        if (photos[key]) {
                            URL.revokeObjectURL(photos[key].url);
                        }

                        photos[key] = {name: result.name, url: URL.createObjectURL(job.file)};
                        (result.warnings || []).forEach(function (warning) {
                            ui.problems.appendChild(el('li', 'message message-warning', format('%1: %2', result.name, warning)));
                        });
                    }
                }

                pump();
            });
        }

        function pump() {
            while (active < PARALLEL && queue.length > 0) {
                uploadOne(queue.shift());
            }

            updateProgress();

            if (active === 0 && queue.length === 0) {
                renderPhotos();
                invalidatePreview();
            }
        }

        var ZIP_PROBLEMS = {
            'unsupported-browser': $t('%1: this browser cannot open ZIP files. Unzip it and drop the folder instead, or use a current Chrome, Edge, Firefox or Safari.'),
            'not-a-zip': $t('%1: not a readable ZIP file.'),
            zip64: $t('%1: this ZIP is too large to open in the browser (over 4 GB). Unzip it and drop the folder instead.'),
            encrypted: $t('%1: password-protected inside the ZIP — left out.'),
            method: $t('%1: compressed in a way the browser cannot open — left out. Re-create the ZIP with your system\'s standard "compress" option.'),
            duplicate: $t('%1: another file in the ZIP has the same name — left out.'),
            damaged: $t('%1: damaged inside the ZIP — left out.')
        };

        function openZip(zip) {
            setStatus(format($t('Opening %1…'), zip.name));
            pendingZips++;

            zipEntries(zip, function (code, path) {
                return format(ZIP_PROBLEMS[code] || ZIP_PROBLEMS.damaged, path);
            }).then(function (result) {
                pendingZips--;
                result.problems.forEach(problem);
                add(result.files);
            });
        }

        function add(files) {
            var sheets = [];

            Array.prototype.forEach.call(files, function (file) {
                var extension = extensionOf(file.name);

                if (extension === 'zip') {
                    openZip(file);
                } else if (extension === 'xlsx') {
                    sheets.push(file);
                } else if (photoExtensions.indexOf(extension) >= 0) {
                    queue.push({kind: 'photo', file: file, attempt: 1});
                    total++;
                } else if (file.name.charAt(0) !== '.') {
                    problem(format($t('%1: not a sheet (.xlsx), a photo (.jpg, .png, .webp) or a ZIP of them — left out.'), file.name));
                }
            });

            if (sheets.length > 1) {
                problem(format($t('Only one sheet can be imported at a time; using %1.'), sheets[sheets.length - 1].name));
            }

            if (sheets.length > 0) {
                // The sheet goes first, so a preview never runs without it.
                queue.unshift({kind: 'sheet', file: sheets[sheets.length - 1], attempt: 1});
                total++;
            }

            invalidatePreview();
            pump();
        }

        function readEntry(entry) {
            return new Promise(function (resolve) {
                if (entry.isFile) {
                    entry.file(function (file) {
                        resolve([file]);
                    }, function () {
                        resolve([]);
                    });

                    return;
                }

                var reader = entry.createReader();
                var collected = [];

                (function readBatch() {
                    // readEntries() hands a directory over in batches until empty.
                    reader.readEntries(function (entries) {
                        if (entries.length === 0) {
                            Promise.all(collected).then(function (lists) {
                                resolve([].concat.apply([], lists));
                            });

                            return;
                        }

                        entries.forEach(function (child) {
                            collected.push(readEntry(child));
                        });
                        readBatch();
                    }, function () {
                        resolve([]);
                    });
                }());
            });
        }

        function describeField(field) {
            var cell = el('div', 'spartrak-import__field');
            var newFiles = field.new.split(',');

            cell.appendChild(el('strong', '', field.label + ': '));

            if (field.old !== '') {
                cell.appendChild(el('del', '', field.old));
                cell.appendChild(document.createTextNode(' → '));
            }

            cell.appendChild(el('span', '', field.new === '' ? $t('(removed)') : field.new));

            newFiles.forEach(function (name) {
                var photo = photos[name.trim().toLowerCase()];

                if (photo) {
                    var img = el('img', 'spartrak-import__thumb');

                    img.src = photo.url;
                    img.width = THUMB;
                    img.height = THUMB;
                    img.alt = '';
                    img.decoding = 'async';
                    cell.appendChild(img);
                }
            });

            return cell;
        }

        function renderMore() {
            pendingChanges.splice(0, PAGE).forEach(function (change) {
                var row = el('tr');
                var what = el('td');

                row.appendChild(el('td', '', change.where));
                row.appendChild(el('td', '', change.isNew ? format($t('%1 (new product)'), change.sku) : change.sku));
                change.fields.forEach(function (field) {
                    what.appendChild(describeField(field));
                });
                row.appendChild(what);
                ui.changeRows.appendChild(row);
            });

            ui.more.hidden = pendingChanges.length === 0;
            ui.more.textContent = format($t('Show %1 more'), Math.min(PAGE, pendingChanges.length));
        }

        function renderPreview(preview) {
            ui.preview.hidden = false;
            ui.summary.textContent = preview.valid
                ? format($t('%1 sheet rows read, %2 unchanged. %3 products will change. Nothing has been saved yet.'), preview.rows, preview.unchanged, preview.changes.length)
                : $t('Fix the problems below, upload the corrected files, and press Check again. Nothing has been saved.');

            ui.errors.textContent = '';
            ui.errors.hidden = preview.errors.length === 0;
            preview.errors.forEach(function (error) {
                ui.errors.appendChild(el('li', '', error));
            });

            ui.changeRows.textContent = '';
            pendingChanges = preview.valid ? preview.changes.slice() : [];
            ui.changes.hidden = pendingChanges.length === 0;
            renderMore();

            ui.apply.disabled = !preview.valid || preview.changes.length === 0;
        }

        ui.files.addEventListener('change', function () {
            add(ui.files.files);
            ui.files.value = '';
        });
        ui.folder.addEventListener('change', function () {
            add(ui.folder.files);
            ui.folder.value = '';
        });
        ui.photos.addEventListener('toggle', renderPhotos);
        ui.more.addEventListener('click', renderMore);

        ui.drop.addEventListener('dragover', function (event) {
            event.preventDefault();
            ui.drop.classList.add('_dragover');
        });
        ui.drop.addEventListener('dragleave', function () {
            ui.drop.classList.remove('_dragover');
        });
        ui.drop.addEventListener('drop', function (event) {
            var items = event.dataTransfer.items;

            event.preventDefault();
            ui.drop.classList.remove('_dragover');

            if (items && items.length && items[0].webkitGetAsEntry) {
                Promise.all(Array.prototype.map.call(items, function (item) {
                    var entry = item.webkitGetAsEntry();

                    return entry ? readEntry(entry) : Promise.resolve([]);
                })).then(function (lists) {
                    add([].concat.apply([], lists));
                });

                return;
            }

            add(event.dataTransfer.files);
        });

        ui.check.addEventListener('click', function () {
            ui.check.disabled = true;
            setStatus($t('Checking every row and photo…'));

            post(config.previewUrl, {}).then(function (result) {
                ui.check.disabled = false;

                if (!result.ok) {
                    setStatus(result.error);

                    return;
                }

                setStatus('');
                renderPreview(result.preview);
            });
        });

        ui.applyForm.addEventListener('submit', function () {
            ui.apply.disabled = true;
            ui.check.disabled = true;
            setStatus($t('Applying… large uploads can take a few minutes. Keep this page open.'));
        });
    };
});
