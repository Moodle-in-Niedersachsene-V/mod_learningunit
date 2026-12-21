/**
 * Free text blocks of learning units (mod_learningunit) in Moodle.
 *
 * The text field belongs to a form outside the response form of the questions. This script saves
 * the text in the background, shows words and characters, keeps the print copy up to date and
 * saves unsaved texts when the learner leaves the page. Without the script the form still works.
 *
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
(function() {
    'use strict';

    /** @type {number} Milliseconds without typing before the text is saved. */
    var IDLE = 10000;

    /**
     * Replaces the placeholders of a string.
     *
     * @param {string} text String with {name} placeholders.
     * @param {Object} values Values by name.
     * @returns {string}
     */
    var fill = function(text, values) {
        return String(text).replace(/\{(\w+)\}/g, function(match, name) {
            return Object.prototype.hasOwnProperty.call(values, name) ? String(values[name]) : match;
        });
    };

    /**
     * Number of words of a text.
     *
     * @param {string} text The text.
     * @returns {number}
     */
    var countWords = function(text) {
        var trimmed = text.trim();
        return trimmed === '' ? 0 : trimmed.split(/\s+/).length;
    };

    var entries = [];

    /**
     * Form data of an entry for the background request.
     *
     * @param {Object} entry The entry.
     * @returns {FormData}
     */
    var formData = function(entry) {
        var data = new FormData(entry.form);
        data.set('text', entry.field.value);
        data.set('ajax', '1');
        return data;
    };

    /**
     * Saves the text of an entry in the background.
     *
     * @param {Object} entry The entry.
     * @returns {Promise}
     */
    var save = function(entry) {
        if (entry.busy) {
            entry.again = true;
            return entry.request;
        }
        window.clearTimeout(entry.timer);
        entry.busy = true;
        entry.again = false;
        var sent = entry.field.value;
        entry.status.textContent = entry.strings.saving;
        entry.request = window.fetch(entry.form.action, {
            method: 'POST',
            body: formData(entry),
            credentials: 'same-origin',
        }).then(function(response) {
            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }
            return response.json();
        }).then(function(result) {
            if (!result || !result.saved) {
                throw new Error('not saved');
            }
            entry.dirty = entry.field.value !== sent;
            entry.status.textContent = entry.dirty ? entry.strings.unsaved : result.message;
            return result;
        }).catch(function() {
            entry.status.textContent = entry.strings.failed;
        }).then(function() {
            entry.busy = false;
            if (entry.again || entry.dirty) {
                entry.timer = window.setTimeout(function() {
                    save(entry);
                }, IDLE);
            }
            return null;
        });
        return entry.request;
    };

    /**
     * Shows words and characters and copies the text for printing.
     *
     * @param {Object} entry The entry.
     */
    var update = function(entry) {
        var text = entry.field.value;
        if (entry.counter) {
            entry.counter.textContent = fill(entry.strings.counter, {
                words: countWords(text),
                chars: text.length,
                max: entry.max,
            });
        }
        if (entry.print) {
            entry.print.textContent = text;
        }
    };

    /**
     * Sets up one free text block.
     *
     * @param {HTMLElement} root The block.
     */
    var setup = function(root) {
        var form = document.getElementById(root.getAttribute('data-formid'));
        var field = root.querySelector('textarea');
        if (!form || !field || !window.fetch || !window.FormData) {
            return;
        }
        var strings = {};
        try {
            strings = JSON.parse(root.getAttribute('data-strings') || '{}');
        } catch (e) {
            strings = {};
        }
        var entry = {
            form: form,
            field: field,
            status: root.querySelector('.mod-learningunit-textentry-status'),
            counter: root.querySelector('.mod-learningunit-textentry-counter'),
            print: root.querySelector('.mod-learningunit-textentry-printtext'),
            max: root.getAttribute('data-max') || '',
            strings: strings,
            dirty: false,
            busy: false,
            again: false,
            timer: 0,
            request: null,
        };
        entries.push(entry);
        update(entry);
        field.addEventListener('input', function() {
            entry.dirty = true;
            entry.status.textContent = strings.unsaved;
            update(entry);
            window.clearTimeout(entry.timer);
            entry.timer = window.setTimeout(function() {
                save(entry);
            }, IDLE);
        });
        field.addEventListener('change', function() {
            if (entry.dirty) {
                save(entry);
            }
        });
        form.addEventListener('submit', function(event) {
            event.preventDefault();
            save(entry);
        });
    };

    // Texts not saved yet go along when the learner leaves the page, for example with the check button.
    window.addEventListener('pagehide', function() {
        entries.forEach(function(entry) {
            if (entry.dirty && navigator.sendBeacon) {
                entry.dirty = !navigator.sendBeacon(entry.form.action, formData(entry));
            }
        });
    });

    var start = function() {
        document.querySelectorAll('.mod-learningunit-textentry[data-formid]').forEach(setup);
        // The print view shows the saved texts: unsaved texts are saved first.
        document.querySelectorAll('a.mod-learningunit-savepdf').forEach(function(link) {
            link.addEventListener('click', function(event) {
                var dirty = entries.filter(function(entry) {
                    return entry.dirty || entry.busy;
                });
                if (!dirty.length) {
                    return;
                }
                event.preventDefault();
                Promise.all(dirty.map(save)).then(function() {
                    window.location.href = link.href;
                    return null;
                }).catch(function() {
                    window.location.href = link.href;
                });
            });
        });
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
