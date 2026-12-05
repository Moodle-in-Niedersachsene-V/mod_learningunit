/**
 * Flashcards of learning units (mod_learningunit), in Moodle and in the SCORM player.
 *
 * The server renders the cards as a list to unfold. This script turns every list into a deck:
 * learners turn a card over and say whether they knew it; cards they did not know come again
 * at the end of the round. Nothing is stored.
 *
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
(function() {
    'use strict';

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
     * Creates an element.
     *
     * @param {string} tag Tag name.
     * @param {string} className Classes.
     * @param {string} text Text content.
     * @returns {HTMLElement}
     */
    var element = function(tag, className, text) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text) {
            node.textContent = text;
        }
        return node;
    };

    /**
     * Shuffles an array in place.
     *
     * @param {Array} list The array.
     * @returns {Array}
     */
    var shuffle = function(list) {
        for (var i = list.length - 1; i > 0; i--) {
            var j = Math.floor(Math.random() * (i + 1));
            var swap = list[i];
            list[i] = list[j];
            list[j] = swap;
        }
        return list;
    };

    /**
     * Turns one list of cards into a deck.
     *
     * @param {HTMLElement} root The element with class lu-flashcards.
     */
    var initDeck = function(root) {
        var str = {};
        try {
            str = JSON.parse(root.getAttribute('data-strings') || '{}');
        } catch (e) {
            return;
        }
        var cards = [];
        root.querySelectorAll('.lu-fc-item').forEach(function(item) {
            var front = item.querySelector('.lu-fc-front');
            var back = item.querySelector('.lu-fc-back');
            if (front && back) {
                cards.push({front: front.innerHTML, back: back.innerHTML});
            }
        });
        if (!cards.length) {
            return;
        }
        var doShuffle = root.getAttribute('data-shuffle') === '1';
        var list = root.querySelector('.lu-fc-list');
        list.hidden = true;

        var status = element('div', 'lu-fc-status', '');
        status.setAttribute('aria-live', 'polite');
        var card = element('div', 'lu-fc-card', '');
        var label = element('div', 'lu-fc-label', '');
        var face = element('div', 'lu-fc-face', '');
        card.appendChild(label);
        card.appendChild(face);
        var hint = element('div', 'lu-fc-hint', str.hint);
        var buttons = element('div', 'lu-fc-buttons', '');
        var flip = element('button', 'btn btn-primary lu-fc-flip', str.flip);
        var known = element('button', 'btn btn-success lu-fc-known', str.known);
        var again = element('button', 'btn btn-secondary lu-fc-again', str.again);
        [flip, known, again].forEach(function(button) {
            button.type = 'button';
            buttons.appendChild(button);
        });
        var done = element('div', 'lu-fc-done', '');
        done.hidden = true;
        [status, card, hint, buttons, done].forEach(function(node) {
            root.appendChild(node);
        });

        var queue = [];
        var missed = {};
        var knownfirst = 0;
        var knowncount = 0;
        var total = 0;
        var flipped = false;

        var show = function() {
            var current = cards[queue[0]];
            label.textContent = flipped ? str.back : str.front;
            face.innerHTML = flipped ? current.back : current.front;
            card.classList.toggle('lu-fc-flipped', flipped);
            known.hidden = !flipped;
            again.hidden = !flipped;
            hint.hidden = flipped;
            status.textContent = fill(str.progress, {number: knowncount + 1, count: total, known: knowncount});
        };

        var start = function(indexes) {
            queue = doShuffle ? shuffle(indexes.slice()) : indexes.slice();
            missed = {};
            knownfirst = 0;
            knowncount = 0;
            total = queue.length;
            flipped = false;
            [status, card, hint, buttons].forEach(function(node) {
                node.hidden = false;
            });
            done.hidden = true;
            show();
        };

        var finish = function() {
            [card, hint, buttons].forEach(function(node) {
                node.hidden = true;
            });
            status.textContent = '';
            done.innerHTML = '';
            done.hidden = false;
            done.appendChild(element('p', 'lu-fc-result', fill(str.done, {count: total, first: knownfirst})));
            var all = element('button', 'btn btn-primary', str.restart);
            all.type = 'button';
            all.addEventListener('click', function() {
                start(cards.map(function(c, index) {
                    return index;
                }));
            });
            done.appendChild(all);
            var hard = Object.keys(missed).map(Number);
            if (hard.length) {
                var hardbutton = element('button', 'btn btn-secondary', fill(str.hard, {count: hard.length}));
                hardbutton.type = 'button';
                hardbutton.addEventListener('click', function() {
                    start(hard);
                });
                done.appendChild(document.createTextNode(' '));
                done.appendChild(hardbutton);
            }
            done.querySelector('button').focus();
        };

        var turn = function() {
            flipped = !flipped;
            show();
        };
        card.addEventListener('click', function(event) {
            // Links inside a card keep working.
            if (!event.target.closest('a')) {
                turn();
            }
        });
        flip.addEventListener('click', turn);
        known.addEventListener('click', function() {
            var index = queue.shift();
            if (!missed[index]) {
                knownfirst++;
            }
            knowncount++;
            flipped = false;
            if (queue.length) {
                show();
                flip.focus();
            } else {
                finish();
            }
        });
        again.addEventListener('click', function() {
            var index = queue.shift();
            missed[index] = true;
            queue.push(index);
            flipped = false;
            show();
            flip.focus();
        });

        start(cards.map(function(c, index) {
            return index;
        }));
    };

    var init = function() {
        document.querySelectorAll('.lu-flashcards').forEach(function(root) {
            if (!root.getAttribute('data-ready')) {
                root.setAttribute('data-ready', '1');
                initDeck(root);
            }
        });
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
