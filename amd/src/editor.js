// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Visual authoring editor for columnconnector.
 * The teacher adds columns and cells and, on each cell from the second column on, chooses
 * the correct connections to the cells of the previous column with checkboxes — as in H5P.
 * The assembled model is written to a hidden field.
 *
 * @module     qtype_columnconnector/editor
 * @copyright  2026 Urmas Vessin
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define([], function() {

    /** @var {Object} allowed HTML elements in the cell text. */
    var ALLOWED_TAGS = {
        P: true, BR: true, DIV: true, SPAN: true, STRONG: true, B: true, EM: true, I: true,
        U: true, UL: true, OL: true, LI: true, A: true, SUB: true, SUP: true, IMG: true
    };

    /** @var {Object} elements that are removed together with their content. */
    var DROP_TAGS = {
        SCRIPT: true, STYLE: true, IFRAME: true, OBJECT: true, EMBED: true, TEMPLATE: true,
        NOSCRIPT: true, SVG: true, MATH: true, LINK: true, META: true, BASE: true, FORM: true,
        INPUT: true, BUTTON: true, TEXTAREA: true, SELECT: true, FRAME: true, FRAMESET: true
    };

    /**
     * Parse HTML into an inert document (scripts do not run, images are not loaded).
     *
     * @param {String} html
     * @return {Document}
     */
    function parseInert(html) {
        return new DOMParser().parseFromString('<!DOCTYPE html><body>' + (html || ''), 'text/html');
    }

    /**
     * Whether the URL is allowed (http, https, mailto or relative without a scheme).
     *
     * @param {String} url
     * @param {Boolean} imageonly whether to allow only http(s)
     * @return {Boolean}
     */
    function safeUrl(url, imageonly) {
        var value = String(url || '').trim();
        if (/^https?:\/\//i.test(value)) {
            return true;
        }
        if (imageonly) {
            return false;
        }
        if (/^mailto:/i.test(value)) {
            return true;
        }
        // Relative address without a scheme (e.g. "/mod/page/view.php?id=1" or "#anchor").
        var compact = value.split('').filter(function(ch) {
            return ch.charCodeAt(0) > 32;
        }).join('');
        return value !== '' && !/^[a-z][a-z0-9+.-]*:/i.test(compact);
    }

    /**
     * Clean one node and its child nodes down to the allowed elements and attributes.
     *
     * @param {Node} node
     */
    function sanitizeNode(node) {
        Array.prototype.slice.call(node.childNodes).forEach(function(child) {
            if (child.nodeType === 3) {
                return;
            }
            if (child.nodeType !== 1) {
                node.removeChild(child);
                return;
            }
            var tag = child.tagName.toUpperCase();
            if (DROP_TAGS[tag]) {
                node.removeChild(child);
                return;
            }
            sanitizeNode(child);
            if (!ALLOWED_TAGS[tag]) {
                // Unknown element: keep the content, remove the element itself.
                while (child.firstChild) {
                    node.insertBefore(child.firstChild, child);
                }
                node.removeChild(child);
                return;
            }
            Array.prototype.slice.call(child.attributes).forEach(function(attr) {
                var name = attr.name.toLowerCase();
                var keep = false;
                if (name === 'style') {
                    keep = /^\s*text-align\s*:\s*(left|center|right|justify)\s*;?\s*$/i.test(attr.value);
                } else if (tag === 'A' && name === 'href') {
                    keep = safeUrl(attr.value, false);
                } else if (tag === 'A' && (name === 'target' || name === 'title')) {
                    keep = true;
                } else if (tag === 'IMG' && name === 'src') {
                    keep = safeUrl(attr.value, true);
                } else if (tag === 'IMG' && (name === 'alt' || name === 'width' || name === 'height')) {
                    keep = true;
                }
                if (!keep) {
                    child.removeAttribute(attr.name);
                }
            });
            if (tag === 'A' && child.getAttribute('target')) {
                child.setAttribute('rel', 'noopener noreferrer');
            }
            if (tag === 'IMG' && !child.getAttribute('src')) {
                node.removeChild(child);
            }
        });
    }

    /**
     * Clean the cell HTML before putting it into the editor.
     *
     * @param {String} html
     * @return {Document} inert document whose body contains the cleaned content
     */
    function sanitizeHtml(html) {
        var doc = parseInert(html);
        sanitizeNode(doc.body);
        return doc;
    }

    /**
     * Remove HTML tags from text.
     *
     * @param {String} html
     * @return {String}
     */
    function stripTags(html) {
        var doc = parseInert(html);
        return (doc.body.textContent || '').trim();
    }

    /**
     * Simple element creator.
     *
     * @param {String} tag
     * @param {Object} attrs
     * @param {String|Node|Array} children
     * @return {Element}
     */
    function el(tag, attrs, children) {
        var node = document.createElement(tag);
        attrs = attrs || {};
        Object.keys(attrs).forEach(function(k) {
            if (k === 'class') {
                node.className = attrs[k];
            } else if (k === 'text') {
                node.textContent = attrs[k];
            } else {
                node.setAttribute(k, attrs[k]);
            }
        });
        if (children === undefined || children === null) {
            return node;
        }
        (Array.isArray(children) ? children : [children]).forEach(function(c) {
            if (c === null || c === undefined) {
                return;
            }
            node.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
        });
        return node;
    }

    /**
     * Editor constructor.
     *
     * @param {Object} config
     */
    function Editor(config) {
        this.config = config;
        this.s = config.strings || {};
        this.root = document.querySelector(config.rootSelector);
        this.input = document.getElementById(config.inputId)
            || document.querySelector('[name="contentjson"]');
        this.numSelect = document.getElementById(config.numColumnsId)
            || document.querySelector('[name="numcolumns"]');
        this.layoutSelect = document.getElementById(config.layoutSelectId)
            || document.querySelector('[name="layoutmode"]');
        if (!this.root) {
            return;
        }
        if (!this.input) {
            this.root.textContent = this.s.loadError || 'Editor could not load.';
            return;
        }

        this.columns = this.loadModel();
        this.ensureColumnCount(this.getNumColumns());

        // State of the uploaded cell images.
        this.imageFiles = [];
        this.imageSelects = [];

        var self = this;
        if (this.numSelect) {
            this.numSelect.addEventListener('change', function() {
                self.ensureColumnCount(self.getNumColumns());
                self.render();
                self.serialize();
            });
        }

        // When the layout (columns/rows) changes, update the wording of the teacher view.
        if (this.layoutSelect) {
            this.layoutSelect.addEventListener('change', function() {
                self.updateCountLabel();
                self.render();
            });
        }

        this.render();
        this.serialize();
        this.updateCountLabel();
        this.loadImageFiles();
    }

    /**
     * @return {Boolean} whether the layout is "rows" (not "columns")
     */
    Editor.prototype.isRows = function() {
        return !!(this.layoutSelect && this.layoutSelect.value === 'rows');
    };

    /**
     * Update the label of the number of columns/rows field according to the layout.
     * Changes only the first text node of the label, keeping the help button etc.
     */
    Editor.prototype.updateCountLabel = function() {
        if (!this.numSelect || !this.numSelect.id) {
            return;
        }
        var label = document.querySelector('label[for="' + this.numSelect.id + '"]');
        if (!label) {
            return;
        }
        var text = this.t(this.isRows() ? 'numRows' : 'numColumns');
        var i;
        for (i = 0; i < label.childNodes.length; i++) {
            if (label.childNodes[i].nodeType === 3
                    && label.childNodes[i].textContent.trim() !== '') {
                label.childNodes[i].textContent = text;
                return;
            }
        }
        label.insertBefore(document.createTextNode(text), label.firstChild);
    };

    /**
     * Translation by language string key.
     *
     * @param {String} key
     * @param {Object} replacements replacements in the form {name: value}
     * @return {String} translation
     */
    Editor.prototype.t = function(key, replacements) {
        var out = this.s[key] || key;
        Object.keys(replacements || {}).forEach(function(p) {
            out = out.replace(p, replacements[p]);
        });
        return out;
    };

    /**
     * @return {Number} selected number of columns
     */
    Editor.prototype.getNumColumns = function() {
        var n = this.numSelect ? parseInt(this.numSelect.value, 10) : this.columns.length;
        return Math.max(2, Math.min(7, n || 2));
    };

    /**
     * Load the model from the hidden field and rebuild the _prev selections of the cells.
     *
     * @return {Array}
     */
    Editor.prototype.loadModel = function() {
        var data = {};
        try {
            data = JSON.parse(this.input.value || '{}');
        } catch (e) {
            data = {};
        }
        var columns = (data.columns || []).map(function(col) {
            return {
                title: col.title || '',
                cells: (col.cells || []).map(function(cell) {
                    return {
                        id: cell.id || '',
                        text: cell.text || '',
                        image: cell.image || '',
                        imageurl: cell.imageurl || '',
                        imageposition: cell.imageposition === 'left' ? 'left' : 'above',
                        imageleftsize: (cell.imageleftsize === 'medium' || cell.imageleftsize === 'large')
                            ? cell.imageleftsize : 'small',
                        imagealign: (cell.imagealign === 'left') ? 'left' : 'center',
                        alt: cell.alt || '',
                        prev: []
                    };
                })
            };
        });

        // Rebuild the _prev connections from the answer key.
        (data.answerkey || []).forEach(function(item) {
            if (!item || !item.from || !item.to) {
                return;
            }
            var lo = item.from;
            var hi = item.to;
            if (hi.col < lo.col) {
                lo = item.to;
                hi = item.from;
            }
            if (hi.col === lo.col + 1 && columns[hi.col] && columns[hi.col].cells[hi.row]) {
                columns[hi.col].cells[hi.row].prev.push(lo.row);
            }
        });

        return columns;
    };

    /**
     * Make sure there are at least the required number of columns, each with at least one cell.
     *
     * @param {Number} n
     */
    Editor.prototype.ensureColumnCount = function(n) {
        while (this.columns.length < n) {
            this.columns.push({title: '', cells: []});
        }
        if (this.columns.length > n) {
            this.columns = this.columns.slice(0, n);
            // Remove connections that refer to removed columns.
            this.columns.forEach(function(col, ci) {
                col.cells.forEach(function(cell) {
                    if (ci === 0) {
                        cell.prev = [];
                    }
                });
            });
        }
        this.columns.forEach(function(col) {
            if (col.cells.length === 0) {
                col.cells.push({id: '', text: '', image: '', imageurl: '', imageposition: 'above',
                    imageleftsize: 'small', imagealign: 'center', alt: '', prev: []});
            }
        });
    };

    /**
     * @return {Element} empty cell
     */
    Editor.prototype.blankCell = function() {
        // The persistent id of a new cell is assigned by the server on save.
        return {id: '', text: '', image: '', imageurl: '', imageposition: 'above',
            imageleftsize: 'small', imagealign: 'center', alt: '', prev: []};
    };

    /**
     * Render the whole editor.
     */
    Editor.prototype.render = function() {
        var self = this;
        var n = this.getNumColumns();
        this.root.innerHTML = '';
        this.imageSelects = [];

        var grid = el('div', {'class': 'cc-editor-grid'});
        for (var c = 0; c < n; c++) {
            grid.appendChild(this.renderColumn(c));
        }
        this.root.appendChild(grid);

        // Adjust the number of rows so that no selections of cells of a removed column remain.
        self.pruneConnections();
    };

    /**
     * Render one column.
     *
     * @param {Number} c
     * @return {Element}
     */
    Editor.prototype.renderColumn = function(c) {
        var self = this;
        var column = this.columns[c];

        var head = el('div', {'class': 'cc-ed-colhead'}, [
            el('strong', {text: this.t(this.isRows() ? 'row' : 'column') + ' ' + (c + 1)})
        ]);

        var title = el('input', {
            type: 'text', 'class': 'form-control cc-ed-title',
            placeholder: this.t(this.isRows() ? 'rowTitle' : 'columnTitle'), value: column.title
        });
        title.addEventListener('input', function() {
            column.title = title.value;
            self.serialize();
        });

        var cells = el('div', {'class': 'cc-ed-cells'});
        column.cells.forEach(function(cell, r) {
            cells.appendChild(self.renderCell(c, r));
        });

        var add = el('button', {
            type: 'button', 'class': 'btn btn-secondary btn-sm cc-ed-addcell'
        }, this.t('addCell'));
        add.addEventListener('click', function() {
            column.cells.push(self.blankCell());
            self.render();
            self.serialize();
        });

        return el('div', {'class': 'cc-ed-column', 'data-col': c},
            [head, title, cells, add]);
    };

    /**
     * Render one cell.
     *
     * @param {Number} c
     * @param {Number} r
     * @return {Element}
     */
    Editor.prototype.renderCell = function(c, r) {
        var self = this;
        var cell = this.columns[c].cells[r];

        var rte = this.makeRichText(cell.text, function(html) {
            cell.text = html;
            // Update the connection labels of the next column, because they refer to this one.
            self.refreshConnectionsForColumn(c + 1);
            self.serialize();
        });
        var text = rte.wrapper;

        var url = el('input', {
            type: 'text', 'class': 'form-control cc-ed-url',
            placeholder: this.t('imageUrl'), value: cell.imageurl
        });
        url.addEventListener('input', function() {
            cell.imageurl = url.value;
            self.serialize();
        });

        // Selection of an uploaded image (drop-down + preview + refresh).
        var imageSelect = el('select', {'class': 'form-control cc-ed-imgsel'});
        var imagePreview = el('img', {'class': 'cc-ed-imgpreview', alt: ''});
        var refreshBtn = el('button', {
            type: 'button', 'class': 'btn btn-secondary btn-sm cc-ed-imgrefresh',
            title: this.t('refreshImages'), 'aria-label': this.t('refreshImages')
        }, '\u21bb');
        this.imageSelects.push({select: imageSelect, cell: cell, preview: imagePreview});
        this.populateImageSelect(imageSelect, cell);
        this.updateImagePreview(imagePreview, cell);
        imageSelect.addEventListener('change', function() {
            cell.image = imageSelect.value;
            self.updateImagePreview(imagePreview, cell);
            self.serialize();
        });
        refreshBtn.addEventListener('click', function() {
            self.loadImageFiles();
        });
        var imageRow = el('div', {'class': 'cc-ed-imgrow'}, [imageSelect, refreshBtn, imagePreview]);

        var position = this.select(['above', 'left'],
            [this.t('imageAbove'), this.t('imageLeft')], cell.imageposition, function(v) {
                cell.imageposition = v;
                alignHalf.style.display = (v === 'above') ? '' : 'none';
                self.serialize();
            });

        var size = this.select(['small', 'medium', 'large'],
            [this.t('sizeSmall'), this.t('sizeMedium'), this.t('sizeLarge')], cell.imageleftsize, function(v) {
                cell.imageleftsize = v;
                self.serialize();
            });

        // Alignment (only for an image above the text; without a label).
        var align = this.select(['left', 'center'],
            [this.t('imageAlignLeft'), this.t('imageAlignCenter')],
            cell.imagealign === 'left' ? 'left' : 'center', function(v) {
                cell.imagealign = v;
                self.serialize();
            });
        var alignHalf = el('div', {'class': 'cc-ed-half'}, [align]);
        alignHalf.style.display = (cell.imageposition === 'above') ? '' : 'none';

        var alt = el('input', {
            type: 'text', 'class': 'form-control cc-ed-alt',
            placeholder: this.t('alt'), value: cell.alt
        });
        alt.addEventListener('input', function() {
            cell.alt = alt.value;
            self.serialize();
        });

        var fields = el('div', {'class': 'cc-ed-fields'}, [
            el('label', {'class': 'cc-ed-flabel', text: this.t('cellText')}), text,
            el('label', {'class': 'cc-ed-flabel', text: this.t('uploadedImage')}), imageRow,
            el('label', {'class': 'cc-ed-flabel', text: this.t('imageUrl')}), url,
            el('div', {'class': 'cc-ed-row'}, [
                el('div', {'class': 'cc-ed-half'},
                    [el('label', {'class': 'cc-ed-flabel', text: this.t('imagePosition')}), position]),
                alignHalf,
                el('div', {'class': 'cc-ed-half'},
                    [el('label', {'class': 'cc-ed-flabel', text: this.t('imageLeftSize')}), size])
            ]),
            el('label', {'class': 'cc-ed-flabel', text: this.t('alt')}), alt
        ]);

        // Selection of connections (from the second column on, refers to the previous column).
        var connections = el('div', {'class': 'cc-ed-conn'});
        if (c >= 1) {
            this.fillConnections(connections, c, r);
        }

        // Toolbar.
        var tools = el('div', {'class': 'cc-ed-tools'}, [
            this.toolButton('▲', this.t('moveUp'), function() {
                self.moveCell(c, r, -1);
            }),
            this.toolButton('▼', this.t('moveDown'), function() {
                self.moveCell(c, r, 1);
            }),
            this.toolButton('✕', this.t('removeCell'), function() {
                self.removeCell(c, r);
            })
        ]);

        var head = el('div', {'class': 'cc-ed-cellhead'}, [
            el('span', {'class': 'cc-ed-cellnum', text: (r + 1) + '.'}),
            tools
        ]);

        return el('div', {'class': 'cc-ed-cell', 'data-col': c, 'data-row': r},
            [head, fields, connections]);
    };

    /**
     * Fill the connection selection block with checkboxes for the cells of the previous column.
     *
     * @param {Element} container
     * @param {Number} c
     * @param {Number} r
     */
    Editor.prototype.fillConnections = function(container, c, r) {
        var self = this;
        var cell = this.columns[c].cells[r];
        var prevCells = this.columns[c - 1] ? this.columns[c - 1].cells : [];

        container.innerHTML = '';
        container.appendChild(el('div', {'class': 'cc-ed-conn-label',
            text: this.t(this.isRows() ? 'correctConnectionsRow' : 'correctConnections')}));

        if (!prevCells.length) {
            container.appendChild(el('div', {'class': 'cc-ed-conn-empty',
                text: this.t('noNeighbourCells')}));
            return;
        }

        var list = el('div', {'class': 'cc-ed-conn-list'});
        prevCells.forEach(function(pcell, pidx) {
            var checked = cell.prev.indexOf(pidx) !== -1;
            var box = el('input', {type: 'checkbox'});
            box.checked = checked;
            box.value = pidx;
            box.addEventListener('change', function() {
                var i = cell.prev.indexOf(pidx);
                if (box.checked && i === -1) {
                    cell.prev.push(pidx);
                } else if (!box.checked && i !== -1) {
                    cell.prev.splice(i, 1);
                }
                self.serialize();
            });
            var label = el('label', {'class': 'cc-ed-conn-item'},
                [box, el('span', {text: self.cellLabel(pcell, pidx)})]);
            list.appendChild(label);
        });
        container.appendChild(list);
    };

    /**
     * Update the connection blocks of all cells in the given column (e.g. when the text
     * of the previous column changed).
     *
     * @param {Number} c
     */
    Editor.prototype.refreshConnectionsForColumn = function(c) {
        if (c < 1 || c >= this.getNumColumns()) {
            return;
        }
        var self = this;
        var cards = this.root.querySelectorAll('.cc-ed-cell[data-col="' + c + '"]');
        cards.forEach(function(card) {
            var r = parseInt(card.getAttribute('data-row'), 10);
            var conn = card.querySelector('.cc-ed-conn');
            if (conn) {
                self.fillConnections(conn, c, r);
            }
        });
    };

    /**
     * Cell label: "(no.) text" as in H5P.
     *
     * @param {Object} cell
     * @param {Number} idx
     * @return {String}
     */
    Editor.prototype.cellLabel = function(cell, idx) {
        var content = stripTags(cell.text) || (cell.alt || '').trim();
        return (idx + 1) + '. ' + (content || this.t('cellFallback'));
    };

    /**
     * Rich text editor for the cell content (counterpart of the H5P html widget).
     * Standalone control: button bar + contenteditable area, saves HTML.
     *
     * @param {String} html initial HTML
     * @param {Function} onchange
     * @return {Object} {wrapper, area}
     */
    Editor.prototype.makeRichText = function(html, onchange) {
        var s = this.s;
        var area = el('div', {
            'class': 'form-control cc-ed-rte-area',
            contenteditable: 'true',
            role: 'textbox',
            'aria-multiline': 'true'
        });
        var clean = sanitizeHtml(html);
        Array.prototype.slice.call(clean.body.childNodes).forEach(function(child) {
            area.appendChild(document.importNode(child, true));
        });

        var commit = function() {
            onchange(area.innerHTML);
        };
        area.addEventListener('input', commit);
        area.addEventListener('blur', commit);

        var exec = function(command, value) {
            area.focus();
            try {
                document.execCommand(command, false, value || null);
            } catch (e) {
                return;
            }
            commit();
        };

        var mkbtn = function(label, title, handler) {
            var b = el('button', {
                type: 'button', 'class': 'btn btn-light btn-sm cc-ed-rte-btn',
                title: title, 'aria-label': title
            }, label);
            b.addEventListener('mousedown', function(e) {
                // Avoid losing the focus before the command is executed.
                e.preventDefault();
            });
            b.addEventListener('click', handler);
            return b;
        };

        var toolbar = el('div', {'class': 'cc-ed-rte-toolbar'}, [
            mkbtn('B', s.rteBold || 'Bold', function() {
                exec('bold');
            }),
            mkbtn('I', s.rteItalic || 'Italic', function() {
                exec('italic');
            }),
            mkbtn('U', s.rteUnderline || 'Underline', function() {
                exec('underline');
            }),
            mkbtn('•', s.rteBullet || 'Bulleted list', function() {
                exec('insertUnorderedList');
            }),
            mkbtn('1.', s.rteNumbered || 'Numbered list', function() {
                exec('insertOrderedList');
            }),
            mkbtn('\u2630\u2190', s.rteAlignLeft || 'Align left', function() {
                exec('justifyLeft');
            }),
            mkbtn('\u2630', s.rteAlignCenter || 'Align center', function() {
                exec('justifyCenter');
            }),
            mkbtn('\u2192\u2630', s.rteAlignRight || 'Align right', function() {
                exec('justifyRight');
            }),
            mkbtn('🔗', s.rteLink || 'Insert link', function() {
                openLinkRow();
            }),
            mkbtn('⌫', s.rteClear || 'Clear formatting', function() {
                exec('removeFormat');
            })
        ]);

        // Link entry row (instead of the browser's prompt() window).
        var savedRange = null;
        var linkInput = el('input', {
            type: 'url', 'class': 'form-control form-control-sm cc-ed-rte-linkinput',
            placeholder: 'https://', 'aria-label': s.rteLinkPrompt || 'Link URL'
        });
        var linkApply = el('button', {type: 'button', 'class': 'btn btn-primary btn-sm'}, s.ok || 'OK');
        var linkCancel = el('button', {type: 'button', 'class': 'btn btn-secondary btn-sm'}, s.cancel || 'Cancel');
        var linkRow = el('div', {'class': 'cc-ed-rte-linkrow'}, [
            el('label', {'class': 'cc-ed-flabel', text: s.rteLinkPrompt || 'Link URL:'}), linkInput, linkApply, linkCancel
        ]);
        linkRow.hidden = true;

        var openLinkRow = function() {
            var sel = window.getSelection();
            savedRange = (sel && sel.rangeCount && area.contains(sel.anchorNode)) ? sel.getRangeAt(0).cloneRange() : null;
            linkInput.value = 'https://';
            linkRow.hidden = false;
            linkInput.focus();
        };
        var closeLinkRow = function() {
            linkRow.hidden = true;
            area.focus();
        };
        var applyLink = function() {
            var href = linkInput.value.trim();
            linkRow.hidden = true;
            area.focus();
            if (savedRange) {
                var sel = window.getSelection();
                sel.removeAllRanges();
                sel.addRange(savedRange);
            }
            if (href && safeUrl(href, false)) {
                exec('createLink', href);
            }
        };
        linkApply.addEventListener('click', applyLink);
        linkCancel.addEventListener('click', closeLinkRow);
        linkInput.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                applyLink();
            } else if (e.key === 'Escape') {
                e.preventDefault();
                closeLinkRow();
            }
        });

        var wrapper = el('div', {'class': 'cc-ed-rte'}, [toolbar, linkRow, area]);
        return {wrapper: wrapper, area: area};
    };

    /**
     * Fill one image selection drop-down with the names of the uploaded files.
     *
     * @param {Element} select
     * @param {Object} cell
     */
    Editor.prototype.populateImageSelect = function(select, cell) {
        var current = cell.image || '';
        select.innerHTML = '';
        var none = el('option', {value: ''}, this.t('noImage'));
        select.appendChild(none);
        var found = false;
        this.imageFiles.forEach(function(f) {
            var opt = el('option', {value: f.name}, f.name);
            if (f.name === current) {
                opt.setAttribute('selected', 'selected');
                found = true;
            }
            select.appendChild(opt);
        });
        // If the saved image is not in the list yet, keep it selectable anyway.
        if (current && !found) {
            var opt2 = el('option', {value: current}, current);
            opt2.setAttribute('selected', 'selected');
            select.appendChild(opt2);
        }
        select.value = current;
    };

    /**
     * Update the image preview of the cell.
     *
     * @param {Element} img
     * @param {Object} cell
     */
    Editor.prototype.updateImagePreview = function(img, cell) {
        var match = null;
        this.imageFiles.forEach(function(f) {
            if (f.name === cell.image) {
                match = f;
            }
        });
        if (cell.image && match && match.url) {
            img.setAttribute('src', match.url);
            img.style.display = '';
        } else {
            img.removeAttribute('src');
            img.style.display = 'none';
        }
    };

    /**
     * Fill all image selections again after the file list has been loaded.
     */
    Editor.prototype.populateImageSelects = function() {
        var self = this;
        this.imageSelects.forEach(function(entry) {
            self.populateImageSelect(entry.select, entry.cell);
            self.updateImagePreview(entry.preview, entry.cell);
        });
    };

    /**
     * Read the list of uploaded cell images from the draft area (Moodle draftfiles AJAX).
     */
    Editor.prototype.loadImageFiles = function() {
        var self = this;
        var inputId = this.config.cellImagesInputId || 'id_cellimages';
        var input = document.getElementById(inputId);
        var itemid = input ? input.value : null;
        if (!itemid || typeof window === 'undefined' || !window.M || !window.M.cfg
                || !window.fetch) {
            return;
        }
        var cfg = window.M.cfg;
        var body = 'sesskey=' + encodeURIComponent(cfg.sesskey)
            + '&client_id=cc&itemid=' + encodeURIComponent(itemid)
            + '&filepath=%2F&draftpath=%2F';
        window.fetch(cfg.wwwroot + '/repository/draftfiles_ajax.php?action=list', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: body
        }).then(function(r) {
            return r.json();
        }).then(function(data) {
            var list = (data && data.list) || [];
            self.imageFiles = list.filter(function(f) {
                return f && !f.children && (f.filename || f.fullname);
            }).map(function(f) {
                return {name: f.filename || f.fullname, url: f.url || f.thumbnail || ''};
            });
            self.populateImageSelects();
            return self.imageFiles;
        }).catch(function() {
            // Silently: if the list cannot be loaded, the fields fall back to the URL and manual selection.
        });
    };

    /**
     * Create a select element.
     *
     * @param {Array} values
     * @param {Array} labels
     * @param {String} current
     * @param {Function} onchange
     * @return {Element}
     */
    Editor.prototype.select = function(values, labels, current, onchange) {
        var sel = el('select', {'class': 'form-control cc-ed-select'});
        values.forEach(function(v, i) {
            var opt = el('option', {value: v, text: labels[i]});
            if (v === current) {
                opt.selected = true;
            }
            sel.appendChild(opt);
        });
        sel.addEventListener('change', function() {
            onchange(sel.value);
        });
        return sel;
    };

    /**
     * Small tool button.
     *
     * @param {String} glyph
     * @param {String} title
     * @param {Function} onclick
     * @return {Element}
     */
    Editor.prototype.toolButton = function(glyph, title, onclick) {
        var b = el('button', {
            type: 'button', 'class': 'btn btn-link btn-sm cc-ed-tool',
            title: title, 'aria-label': title
        }, glyph);
        b.addEventListener('click', onclick);
        return b;
    };

    /**
     * Move a cell up/down and convert the connection references.
     *
     * @param {Number} c
     * @param {Number} r
     * @param {Number} delta
     */
    Editor.prototype.moveCell = function(c, r, delta) {
        var cells = this.columns[c].cells;
        var target = r + delta;
        if (target < 0 || target >= cells.length) {
            return;
        }
        var tmp = cells[r];
        cells[r] = cells[target];
        cells[target] = tmp;

        // References from the next column to this column must swap r <-> target.
        if (c + 1 < this.columns.length) {
            this.columns[c + 1].cells.forEach(function(cell) {
                cell.prev = cell.prev.map(function(p) {
                    if (p === r) {
                        return target;
                    }
                    if (p === target) {
                        return r;
                    }
                    return p;
                });
            });
        }
        this.render();
        this.serialize();
    };

    /**
     * Remove a cell and tidy up the references.
     *
     * @param {Number} c
     * @param {Number} r
     */
    Editor.prototype.removeCell = function(c, r) {
        var cells = this.columns[c].cells;
        if (cells.length <= 1) {
            return;
        }
        cells.splice(r, 1);

        // References from the next column: remove r, shift the larger ones down by one.
        if (c + 1 < this.columns.length) {
            this.columns[c + 1].cells.forEach(function(cell) {
                cell.prev = cell.prev.filter(function(p) {
                    return p !== r;
                }).map(function(p) {
                    return p > r ? p - 1 : p;
                });
            });
        }
        this.render();
        this.serialize();
    };

    /**
     * Remove connection references that point outside the existing cells.
     */
    Editor.prototype.pruneConnections = function() {
        var self = this;
        this.columns.forEach(function(col, ci) {
            col.cells.forEach(function(cell) {
                if (ci === 0) {
                    cell.prev = [];
                    return;
                }
                var prevCount = self.columns[ci - 1].cells.length;
                cell.prev = cell.prev.filter(function(p) {
                    return p >= 0 && p < prevCount;
                });
            });
        });
    };

    /**
     * Write the canonical model to the hidden field.
     */
    Editor.prototype.serialize = function() {
        var n = this.getNumColumns();
        var columns = [];
        var answerkey = [];

        for (var c = 0; c < n; c++) {
            var col = this.columns[c] || {title: '', cells: []};
            var cells = col.cells.map(function(cell) {
                return {
                    id: cell.id || '',
                    text: cell.text || '',
                    image: cell.image || '',
                    imageurl: cell.imageurl || '',
                    imageposition: cell.imageposition === 'left' ? 'left' : 'above',
                    imageleftsize: (cell.imageleftsize === 'medium' || cell.imageleftsize === 'large')
                        ? cell.imageleftsize : 'small',
                    imagealign: (cell.imagealign === 'left') ? 'left' : 'center',
                    alt: cell.alt || ''
                };
            });
            columns.push({title: col.title || '', cells: cells});
        }

        var seen = {};
        var self = this;
        var collect = function(k) {
            var prevcount = self.columns[k - 1] ? self.columns[k - 1].cells.length : 0;
            self.columns[k].cells.forEach(function(cell, r) {
                (cell.prev || []).forEach(function(p) {
                    if (p < 0 || p >= prevcount) {
                        return;
                    }
                    var key = (k - 1) + ':' + p + '-' + k + ':' + r;
                    if (seen[key]) {
                        return;
                    }
                    seen[key] = true;
                    answerkey.push({
                        from: {col: k - 1, row: p},
                        to: {col: k, row: r}
                    });
                });
            });
        };
        for (var k = 1; k < n; k++) {
            collect(k);
        }

        this.input.value = JSON.stringify({columns: columns, answerkey: answerkey});
    };

    return {
        /**
         * Start the editor.
         *
         * @param {String} rootSelector selector of the editor root element; the settings are in its data-config attribute
         */
        init: function(rootSelector) {
            var attempts = 0;
            var start = function() {
                var root = document.querySelector(rootSelector);
                if (!root) {
                    if (attempts++ < 50) {
                        window.setTimeout(start, 100);
                    }
                    return;
                }
                var config = {};
                try {
                    config = JSON.parse(root.getAttribute('data-config') || '{}');
                } catch (e) {
                    config = {};
                }
                config.rootSelector = rootSelector;
                new Editor(config);
            };
            if (document.readyState !== 'loading') {
                start();
            } else {
                document.addEventListener('DOMContentLoaded', start);
            }
        }
    };
});
