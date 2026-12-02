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
 * Interactive player for columnconnector: connecting cells with lines.
 *
 * @module     qtype_columnconnector/player
 * @copyright  2026 Urmas Vessin
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define([], function() {

    var NS = 'http://www.w3.org/2000/svg';

    /**
     * Direction-independent connection key.
     *
     * @param {Object} conn
     * @return {String}
     */
    function connKey(conn) {
        var a = conn.from;
        var b = conn.to;
        if (b.col < a.col || (b.col === a.col && b.row < a.row)) {
            a = conn.to;
            b = conn.from;
        }
        return a.col + ':' + a.row + '-' + b.col + ':' + b.row;
    }

    /**
     * Normalise a connection so that from is the smaller position.
     *
     * @param {Object} from
     * @param {Object} to
     * @return {Object}
     */
    function makeConnection(from, to) {
        if (to.col < from.col || (to.col === from.col && to.row < from.row)) {
            return {from: {col: to.col, row: to.row}, to: {col: from.col, row: from.row}};
        }
        return {from: {col: from.col, row: from.row}, to: {col: to.col, row: to.row}};
    }

    /**
     * Player constructor.
     *
     * @param {Object} config
     */
    function Player(config) {
        this.config = config;
        this.container = document.getElementById(config.containerId);
        if (!this.container) {
            return;
        }
        this.input = document.querySelector('[name="' + config.inputName + '"]');
        this.svg = this.container.querySelector('.cc-lines');
        this.stage = this.container.querySelector('.cc-stage');
        this.status = this.container.querySelector('.cc-sr-status');
        this.layoutMode = config.layoutMode;
        this.lineStyle = config.lineStyle;
        this.readonly = !!config.readonly;
        this.active = null;

        // State computed by the server (correct/incorrect) for each learner connection, if it may be shown.
        this.statusMap = {};
        this.connections = [];
        this.seen = {};
        (config.connections || []).forEach(function(conn) {
            if (this.addConnection(conn.from, conn.to, true) && conn.status) {
                this.statusMap[connKey(makeConnection(conn.from, conn.to))] = conn.status;
            }
        }.bind(this));

        this.bind();
        this.redraw();
    }

    /**
     * Add a connection (if it is not a duplicate and the columns are neighbours).
     *
     * @param {Object} from
     * @param {Object} to
     * @param {Boolean} silent
     * @return {Boolean}
     */
    Player.prototype.addConnection = function(from, to, silent) {
        if (Math.abs(from.col - to.col) !== 1) {
            if (!silent) {
                this.announce(this.config.strings.invalidTarget);
            }
            return false;
        }
        var conn = makeConnection(from, to);
        var key = connKey(conn);
        if (this.seen[key]) {
            return false;
        }
        this.seen[key] = true;
        this.connections.push(conn);
        if (!silent) {
            this.sync();
            this.redraw();
            this.announce(this.format(this.config.strings.added, this.describe(conn)));
        }
        return true;
    };

    /**
     * Remove a connection by its key.
     *
     * @param {String} key
     */
    Player.prototype.removeConnection = function(key) {
        var removed = null;
        this.connections = this.connections.filter(function(conn) {
            if (connKey(conn) === key) {
                removed = conn;
                return false;
            }
            return true;
        });
        delete this.seen[key];
        delete this.statusMap[key];
        this.sync();
        this.redraw();
        if (removed) {
            this.announce(this.format(this.config.strings.removed, this.describe(removed)));
        }
    };

    /**
     * Description of a connection for announcements.
     *
     * @param {Object} conn
     * @return {String}
     */
    Player.prototype.describe = function(conn) {
        return this.cellLabel(conn.from) + ' \u2013 ' + this.cellLabel(conn.to);
    };

    /**
     * Name of a cell for announcements.
     *
     * @param {Object} pos
     * @return {String}
     */
    Player.prototype.cellLabel = function(pos) {
        var cell = this.findCell(pos);
        if (!cell) {
            return '';
        }
        return cell.getAttribute('data-label') || cell.textContent.trim();
    };

    /**
     * Replace {$a} in a language string.
     *
     * @param {String} template
     * @param {String} value
     * @return {String}
     */
    Player.prototype.format = function(template, value) {
        return String(template || '').split('{$a}').join(value);
    };

    /**
     * Bind the events.
     */
    Player.prototype.bind = function() {
        var self = this;

        if (!this.readonly) {
            // A cell is selected with a separate button; links in the cell content work independently.
            this.container.querySelectorAll('.cc-cell-select').forEach(function(button) {
                button.addEventListener('click', function() {
                    self.onCellClick(button.closest('.cc-cell'));
                });
            });

            var clear = this.container.querySelector('.cc-clear');
            if (clear) {
                clear.addEventListener('click', function() {
                    self.connections = [];
                    self.seen = {};
                    self.statusMap = {};
                    self.active = null;
                    self.clearSelection();
                    self.sync();
                    self.redraw();
                    self.announce(self.config.strings.cleared);
                });
            }

            // Escape cancels the cell selection.
            this.container.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && self.active) {
                    self.active = null;
                    self.clearSelection();
                    self.redraw();
                }
            });
        }

        window.addEventListener('resize', function() {
            self.redraw();
        });

        // Watch the width of the work area: collapsing Moodle's course index/block drawer changes
        // the width through the CSS layout (without window resize), and the lines must follow.
        if (typeof ResizeObserver !== 'undefined' && this.stage) {
            var observer = new ResizeObserver(function() {
                if (self.resizeScheduled) {
                    return;
                }
                self.resizeScheduled = true;
                var reflow = function() {
                    self.resizeScheduled = false;
                    self.redraw();
                };
                if (window.requestAnimationFrame) {
                    window.requestAnimationFrame(reflow);
                } else {
                    reflow();
                }
            });
            observer.observe(this.stage);
            this.resizeObserver = observer;
        }

        // Preview line from the selected cell to the cursor (as in H5P).
        if (!this.readonly && this.stage) {
            this.stage.addEventListener('mousemove', function(e) {
                if (!self.active) {
                    return;
                }
                var rect = self.stage.getBoundingClientRect();
                self.previewPoint = {x: e.clientX - rect.left, y: e.clientY - rect.top};
                self.redraw();
            });
        }
    };

    /**
     * Cell click: select or connect.
     *
     * @param {Element} cell
     */
    Player.prototype.onCellClick = function(cell) {
        var pos = {col: parseInt(cell.getAttribute('data-col'), 10),
                   row: parseInt(cell.getAttribute('data-row'), 10)};

        if (!this.active) {
            this.select(pos);
            return;
        }

        if (this.active.col === pos.col && this.active.row === pos.row) {
            this.active = null;
            this.clearSelection();
            this.redraw();
            return;
        }

        if (Math.abs(this.active.col - pos.col) !== 1) {
            this.announce(this.config.strings.invalidTarget);
            return;
        }

        // Selecting an already connected pair again removes the connection (usable with the keyboard).
        var key = connKey(makeConnection(this.active, pos));
        var from = this.active;
        this.active = null;
        this.clearSelection();
        if (this.seen[key]) {
            this.removeConnection(key);
        } else {
            this.addConnection(from, pos);
        }
        this.redraw();
    };

    /**
     * Select a cell and highlight the valid targets.
     *
     * @param {Object} pos
     */
    Player.prototype.select = function(pos) {
        var self = this;
        this.active = pos;
        this.clearSelection();
        var cells = this.container.querySelectorAll('.cc-cell');
        cells.forEach(function(cell) {
            var c = parseInt(cell.getAttribute('data-col'), 10);
            var r = parseInt(cell.getAttribute('data-row'), 10);
            if (c === pos.col && r === pos.row) {
                cell.classList.add('cc-cell-selected');
                self.setPressed(cell, true);
            } else if (Math.abs(c - pos.col) === 1) {
                cell.classList.add('cc-cell-valid-target');
            }
        });
        this.announce(this.format(this.config.strings.selected, this.cellLabel(pos)));
    };

    /**
     * Remove all selection classes.
     */
    Player.prototype.clearSelection = function() {
        this.previewPoint = null;
        var self = this;
        this.container.querySelectorAll('.cc-cell').forEach(function(cell) {
            cell.classList.remove('cc-cell-selected', 'cc-cell-valid-target');
            self.setPressed(cell, false);
        });
    };

    /**
     * Set the state of the cell selection button.
     *
     * @param {Element} cell
     * @param {Boolean} pressed
     */
    Player.prototype.setPressed = function(cell, pressed) {
        var button = cell.querySelector('.cc-cell-select');
        if (button) {
            button.setAttribute('aria-pressed', pressed ? 'true' : 'false');
        }
    };

    /**
     * Write the current connections to the hidden field.
     */
    Player.prototype.sync = function() {
        if (this.input) {
            this.input.value = JSON.stringify(this.connections);
        }
    };

    /**
     * Redraw all lines.
     */
    Player.prototype.redraw = function() {
        if (!this.svg || !this.stage) {
            return;
        }
        while (this.svg.firstChild) {
            this.svg.removeChild(this.svg.firstChild);
        }

        var self = this;

        this.connections.forEach(function(conn) {
            var cls = 'cc-line';
            var status = self.statusMap[connKey(conn)] || null;
            if (status) {
                cls += ' cc-line-' + status;
            }
            self.drawPath(conn, cls, true);
            if (status) {
                self.drawFeedbackIcon(conn, status);
            }
        });

        // Missing correct connections (the server sends them only if the right answer may be shown).
        (this.config.missing || []).forEach(function(item) {
            var conn = makeConnection(item.from, item.to);
            if (!self.seen[connKey(conn)]) {
                self.drawPath(conn, 'cc-line cc-line-missing', false);
            }
        });

        // Preview line from the selected cell to the cursor.
        if (!this.readonly && this.active && this.previewPoint) {
            var start = this.edgePointTowardPoint(this.active, this.previewPoint);
            if (start) {
                var path = document.createElementNS(NS, 'path');
                path.setAttribute('d', this.pathDefinition(start, this.previewPoint));
                path.setAttribute('class', 'cc-line-preview');
                this.svg.appendChild(path);
            }
        }
    };

    /**
     * Anchor point on the cell edge in the direction of the given coordinate.
     *
     * @param {Object} pos
     * @param {Object} point
     * @return {Object|null}
     */
    Player.prototype.edgePointTowardPoint = function(pos, point) {
        var cell = this.findCell(pos);
        if (!cell) {
            return null;
        }
        var rect = cell.getBoundingClientRect();
        var stageRect = this.stage.getBoundingClientRect();
        var centerX = rect.left + rect.width / 2 - stageRect.left;
        var centerY = rect.top + rect.height / 2 - stageRect.top;
        if (this.layoutMode === 'rows') {
            return {x: centerX, y: point.y < centerY ? rect.top - stageRect.top : rect.bottom - stageRect.top};
        }
        return {x: point.x < centerX ? rect.left - stageRect.left : rect.right - stageRect.left, y: centerY};
    };

    /**
     * Draw one line.
     *
     * @param {Object} conn
     * @param {String} className
     * @param {Boolean} clickable
     */
    Player.prototype.drawPath = function(conn, className, clickable) {
        var start = this.edgePoint(conn.from, conn.to);
        var end = this.edgePoint(conn.to, conn.from);
        if (!start || !end) {
            return;
        }
        var path = document.createElementNS(NS, 'path');
        path.setAttribute('d', this.pathDefinition(start, end));
        path.setAttribute('class', className);

        if (clickable && !this.readonly) {
            var self = this;
            var key = connKey(conn);
            path.style.pointerEvents = 'stroke';
            path.style.cursor = 'pointer';
            path.addEventListener('click', function(e) {
                e.preventDefault();
                self.removeConnection(key);
            });
        }
        this.svg.appendChild(path);
    };

    /**
     * Draw the feedback icon (✓ correct, × incorrect) in the middle of the line (as in H5P).
     *
     * @param {Object} conn
     * @param {String} status 'correct' or 'incorrect'
     */
    Player.prototype.drawFeedbackIcon = function(conn, status) {
        var start = this.edgePoint(conn.from, conn.to);
        var end = this.edgePoint(conn.to, conn.from);
        if (!start || !end) {
            return;
        }
        var mid = this.pathMidpoint(start, end);
        var group = document.createElementNS(NS, 'g');
        group.setAttribute('class', 'cc-feedback-icon cc-feedback-icon-' + status);
        group.setAttribute('aria-hidden', 'true');
        group.setAttribute('transform', 'translate(' + mid.x + ' ' + mid.y + ')');

        var circle = document.createElementNS(NS, 'circle');
        circle.setAttribute('r', '11');
        circle.setAttribute('cx', '0');
        circle.setAttribute('cy', '0');

        var text = document.createElementNS(NS, 'text');
        text.setAttribute('x', '0');
        text.setAttribute('y', '0');
        text.setAttribute('text-anchor', 'middle');
        text.setAttribute('dominant-baseline', 'central');
        text.textContent = status === 'correct' ? '\u2713' : '\u00d7';

        group.appendChild(circle);
        group.appendChild(text);
        this.svg.appendChild(group);
    };

    /**
     * Midpoint of the line (t=0.5) — the average for a straight line, the Bézier midpoint for a curved one.
     *
     * @param {Object} start
     * @param {Object} end
     * @return {Object}
     */
    Player.prototype.pathMidpoint = function(start, end) {
        if (this.lineStyle === 'straight') {
            return {x: (start.x + end.x) / 2, y: (start.y + end.y) / 2};
        }
        var c1;
        var c2;
        if (this.layoutMode === 'rows') {
            var dy = Math.max(40, Math.abs(end.y - start.y) * 0.45);
            c1 = {x: start.x, y: start.y + (end.y > start.y ? dy : -dy)};
            c2 = {x: end.x, y: end.y + (end.y > start.y ? -dy : dy)};
        } else {
            var dx = Math.max(40, Math.abs(end.x - start.x) * 0.45);
            c1 = {x: start.x + (end.x > start.x ? dx : -dx), y: start.y};
            c2 = {x: end.x + (end.x > start.x ? -dx : dx), y: end.y};
        }
        // Point of a cubic Bézier at t=0.5: (P0 + 3P1 + 3P2 + P3) / 8.
        return {
            x: (start.x + 3 * c1.x + 3 * c2.x + end.x) / 8,
            y: (start.y + 3 * c1.y + 3 * c2.y + end.y) / 8
        };
    };

    /**
     * Find the anchor point on the cell edge in the direction of another cell.
     *
     * @param {Object} pos
     * @param {Object} other
     * @return {Object|null}
     */
    Player.prototype.edgePoint = function(pos, other) {
        var cell = this.findCell(pos);
        var otherCell = this.findCell(other);
        if (!cell || !otherCell) {
            return null;
        }
        var rect = cell.getBoundingClientRect();
        var stageRect = this.stage.getBoundingClientRect();
        var otherRect = otherCell.getBoundingClientRect();
        var centerX = rect.left + rect.width / 2 - stageRect.left;
        var centerY = rect.top + rect.height / 2 - stageRect.top;
        var otherCenterX = otherRect.left + otherRect.width / 2 - stageRect.left;
        var otherCenterY = otherRect.top + otherRect.height / 2 - stageRect.top;

        if (this.layoutMode === 'rows') {
            return {
                x: centerX,
                y: otherCenterY < centerY ? rect.top - stageRect.top : rect.bottom - stageRect.top
            };
        }
        return {
            x: otherCenterX < centerX ? rect.left - stageRect.left : rect.right - stageRect.left,
            y: centerY
        };
    };

    /**
     * The d attribute of the line (straight or curved).
     *
     * @param {Object} start
     * @param {Object} end
     * @return {String}
     */
    Player.prototype.pathDefinition = function(start, end) {
        if (this.lineStyle === 'straight') {
            return 'M ' + start.x + ' ' + start.y + ' L ' + end.x + ' ' + end.y;
        }
        if (this.layoutMode === 'rows') {
            var dy = Math.max(40, Math.abs(end.y - start.y) * 0.45);
            return 'M ' + start.x + ' ' + start.y +
                ' C ' + start.x + ' ' + (start.y + (end.y > start.y ? dy : -dy)) +
                ' ' + end.x + ' ' + (end.y + (end.y > start.y ? -dy : dy)) +
                ' ' + end.x + ' ' + end.y;
        }
        var dx = Math.max(40, Math.abs(end.x - start.x) * 0.45);
        return 'M ' + start.x + ' ' + start.y +
            ' C ' + (start.x + (end.x > start.x ? dx : -dx)) + ' ' + start.y +
            ' ' + (end.x + (end.x > start.x ? -dx : dx)) + ' ' + end.y +
            ' ' + end.x + ' ' + end.y;
    };

    /**
     * @param {Object} pos
     * @return {Element|null}
     */
    Player.prototype.findCell = function(pos) {
        return this.container.querySelector(
            '.cc-cell[data-col="' + pos.col + '"][data-row="' + pos.row + '"]');
    };

    /**
     * Announce to the screen reader.
     *
     * @param {String} message
     */
    Player.prototype.announce = function(message) {
        if (this.status && message) {
            this.status.textContent = message;
        }
    };

    return {
        /**
         * Start the player.
         *
         * @param {String} containerId container id; the settings are in its data-config attribute
         */
        init: function(containerId) {
            // Wait until the layout is ready before drawing the lines.
            var start = function() {
                var container = document.getElementById(containerId);
                if (!container) {
                    return;
                }
                var config;
                try {
                    config = JSON.parse(container.getAttribute('data-config') || '{}');
                } catch (e) {
                    return;
                }
                config.containerId = containerId;
                new Player(config);
            };
            if (document.readyState === 'complete') {
                start();
            } else {
                window.addEventListener('load', start);
            }
        }
    };
});
