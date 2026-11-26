/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 *
 * Opens a .zip IN THE BROWSER and hands back its files, so a ZIP dropped on
 * the import page goes through exactly the same per-file upload and server
 * checks as files dropped one by one. The server never unzips anything:
 * no zip-slip, no zip bomb on the server, no upload limit on the ZIP itself.
 *
 * No library: the ZIP's central directory is read here (the format is a few
 * fixed-size records), and deflated entries are inflated by the browser's
 * own DecompressionStream. Entries are read one slice at a time, so a large
 * ZIP is never held in memory whole.
 *
 * Folders inside the ZIP are flattened ("photos/0001.jpg" is 0001.jpg) — the
 * import matches photos by name. Folder entries, hidden files and the
 * __MACOSX/ resource forks macOS adds are skipped. Encrypted entries, ZIP64
 * archives and unknown compression methods are reported, not guessed at.
 */
define([], function () {
    'use strict';

    var EOCD = 0x06054b50;
    var CENTRAL = 0x02014b50;
    var LOCAL = 0x04034b50;
    var EOCD_MIN = 22;
    var COMMENT_MAX = 0xffff;
    var STORED = 0;
    var DEFLATED = 8;

    function bytes(blob) {
        return blob.arrayBuffer().then(function (buffer) {
            return new DataView(buffer);
        });
    }

    function text(view, offset, length, utf8) {
        var raw = new Uint8Array(view.buffer, view.byteOffset + offset, length);

        return new TextDecoder(utf8 ? 'utf-8' : 'ibm866').decode(raw);
    }

    function findEnd(zip) {
        var start = Math.max(0, zip.size - EOCD_MIN - COMMENT_MAX);

        return bytes(zip.slice(start)).then(function (view) {
            for (var i = view.byteLength - EOCD_MIN; i >= 0; i--) {
                if (view.getUint32(i, true) === EOCD) {
                    return {
                        count: view.getUint16(i + 10, true),
                        size: view.getUint32(i + 12, true),
                        offset: view.getUint32(i + 16, true)
                    };
                }
            }

            throw new Error('not-a-zip');
        });
    }

    function readDirectory(zip, end) {
        if (end.offset === 0xffffffff || end.count === 0xffff) {
            throw new Error('zip64');
        }

        return bytes(zip.slice(end.offset, end.offset + end.size)).then(function (view) {
            var entries = [];
            var p = 0;

            for (var n = 0; n < end.count; n++) {
                if (view.getUint32(p, true) !== CENTRAL) {
                    throw new Error('not-a-zip');
                }

                var flags = view.getUint16(p + 8, true);
                var nameLength = view.getUint16(p + 28, true);

                entries.push({
                    encrypted: (flags & 1) === 1,
                    method: view.getUint16(p + 10, true),
                    compressedSize: view.getUint32(p + 20, true),
                    size: view.getUint32(p + 24, true),
                    localOffset: view.getUint32(p + 42, true),
                    path: text(view, p + 46, nameLength, (flags & 0x800) !== 0)
                });
                p += 46 + nameLength + view.getUint16(p + 30, true) + view.getUint16(p + 32, true);
            }

            return entries;
        });
    }

    function extract(zip, entry) {
        return bytes(zip.slice(entry.localOffset, entry.localOffset + 30)).then(function (header) {
            if (header.getUint32(0, true) !== LOCAL) {
                throw new Error('not-a-zip');
            }

            var start = entry.localOffset + 30 + header.getUint16(26, true) + header.getUint16(28, true);
            var data = zip.slice(start, start + entry.compressedSize);

            if (entry.method === STORED) {
                return data;
            }

            return new Response(data.stream().pipeThrough(new DecompressionStream('deflate-raw'))).blob();
        });
    }

    function baseName(path) {
        return path.replace(/\\/g, '/').split('/').pop();
    }

    /**
     * @param {Blob} zip the dropped .zip
     * @param {function(string, string): string} describe (problem code, entry path) => message for the admin
     * @returns {Promise<{files: File[], problems: string[]}>}
     */
    return function (zip, describe) {
        if (typeof DecompressionStream === 'undefined') {
            return Promise.resolve({files: [], problems: [describe('unsupported-browser', zip.name || '')]});
        }

        return findEnd(zip).then(function (end) {
            return readDirectory(zip, end);
        }).then(function (entries) {
            var files = [];
            var problems = [];
            var seen = {};

            // One entry after another: memory stays at one photo at a time.
            return entries.reduce(function (chain, entry) {
                return chain.then(function () {
                    var name = baseName(entry.path);

                    if (name === '' || name.charAt(0) === '.' || /(^|\/)__MACOSX\//.test(entry.path)) {
                        return;
                    }

                    if (entry.encrypted || entry.size === 0xffffffff || entry.compressedSize === 0xffffffff) {
                        problems.push(describe(entry.encrypted ? 'encrypted' : 'zip64', entry.path));

                        return;
                    }

                    if (entry.method !== STORED && entry.method !== DEFLATED) {
                        problems.push(describe('method', entry.path));

                        return;
                    }

                    if (seen[name.toLowerCase()]) {
                        problems.push(describe('duplicate', entry.path));

                        return;
                    }

                    seen[name.toLowerCase()] = true;

                    return extract(zip, entry).then(function (blob) {
                        // The size the ZIP declared, or the entry is damaged.
                        if (blob.size !== entry.size) {
                            problems.push(describe('damaged', entry.path));

                            return;
                        }

                        files.push(new File([blob], name, {lastModified: Date.now()}));
                    }, function () {
                        problems.push(describe('damaged', entry.path));
                    });
                });
            }, Promise.resolve()).then(function () {
                return {files: files, problems: problems};
            });
        }).catch(function (error) {
            return {files: [], problems: [describe(error && error.message === 'zip64' ? 'zip64' : 'not-a-zip', zip.name || '')]};
        });
    };
});
