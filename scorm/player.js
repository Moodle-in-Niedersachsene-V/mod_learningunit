/**
 * Player for learning units exported as SCORM 1.2 package (mod_learningunit).
 *
 * Shows one page at a time with table of contents, checks the questions, follows the
 * page rules (guided navigation) and reports score and status to the LMS.
 *
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
(function() {
    'use strict';

    // Errors are shown on the page, so they can be reported without browser tools.
    var showError = function(error) {
        var main = document.querySelector('.lu-main') || document.body;
        var box = document.createElement('div');
        box.className = 'lu-error';
        box.setAttribute('role', 'alert');
        box.textContent = 'Player error: ' + (error && error.message ? error.message : String(error))
            + (error && error.stack ? ' | ' + String(error.stack).split('\n').slice(0, 3).join(' | ') : '');
        main.insertBefore(box, main.firstChild);
    };
    window.addEventListener('error', function(event) {
        showError(event.error || event.message);
    });

    var data = JSON.parse(document.getElementById('lu-data').textContent);
    var str = data.strings;
    var pages = data.pages;
    var questions = data.questions;
    var keys = pages.map(function(page) {
        return page.key;
    });
    var state = {viewed: [], answers: {}, current: keys[0] || null, texts: {}};
    // Texts of the free text blocks did not fit into the saved data of the LMS.
    var textsTooLong = false;

    // SCORM 1.2 API of the LMS, if there is one.
    var api = null;
    var findApi = function(win) {
        var tries = 0;
        while (win && !win.API && win.parent && win.parent !== win && tries < 10) {
            win = win.parent;
            tries++;
        }
        return win && win.API ? win.API : null;
    };
    api = findApi(window) || (window.opener ? findApi(window.opener) : null);
    if (api) {
        api.LMSInitialize('');
        try {
            var saved = JSON.parse(api.LMSGetValue('cmi.suspend_data') || '{}');
            if (saved && saved.v) {
                state.viewed = saved.v;
                state.answers = saved.a || {};
                state.current = keys.indexOf(saved.c) >= 0 ? saved.c : state.current;
                state.texts = saved.t && typeof saved.t === 'object' ? saved.t : {};
            }
        } catch (e) {
            // Saved data that cannot be read is ignored.
        }
    }

    var pageByKey = function(key) {
        return pages[keys.indexOf(key)];
    };
    var isViewed = function(key) {
        return state.viewed.indexOf(key) >= 0;
    };
    var isFinished = function(qkey) {
        return Boolean(state.answers[qkey]);
    };
    var pageFinished = function(page) {
        return page.questions.every(isFinished);
    };
    var nextInOrder = function(key) {
        var index = keys.indexOf(key);
        return index >= 0 && index + 1 < keys.length ? keys[index + 1] : 'end';
    };

    // Percent of the marks of a page, or null while questions are open.
    var pagePercent = function(page) {
        if (!page.questions.length || !pageFinished(page)) {
            return null;
        }
        var mark = 0;
        var max = 0;
        page.questions.forEach(function(qkey) {
            mark += state.answers[qkey].f * questions[qkey].mark;
            max += questions[qkey].mark;
        });
        return max > 0 ? mark * 100 / max : 100;
    };

    // Where a page leads to: page key, 'end', or null while not decided.
    var successor = function(page) {
        if (data.navigation === 'guided' && page.rule) {
            var source = pageByKey(page.rule.source);
            if (source && source.questions.length) {
                var percent = pagePercent(source);
                if (percent === null) {
                    return null;
                }
                var target = percent + 0.00001 >= page.rule.threshold ? page.rule.pass : page.rule.fail;
                return target === 'next' ? nextInOrder(page.key) : target;
            }
        }
        return nextInOrder(page.key);
    };
    var blocks = function(page) {
        return data.requireanswered && !pageFinished(page);
    };

    // The way of the learner (guided navigation).
    var way = function() {
        var path = [];
        var ended = false;
        var current = keys[0];
        while (current) {
            path.push(current);
            var page = pageByKey(current);
            if (!isViewed(current) || blocks(page)) {
                break;
            }
            var next = successor(page);
            if (next === null) {
                break;
            }
            if (next === 'end') {
                ended = true;
                break;
            }
            if (path.indexOf(next) >= 0 || keys.indexOf(next) < 0) {
                break;
            }
            current = next;
        }
        return {path: path, ended: ended};
    };

    var navigation = function() {
        if (data.navigation === 'free') {
            return {
                reachable: keys.slice(),
                skipped: [],
                ended: keys.length > 0 && isViewed(keys[keys.length - 1]),
                path: keys.slice()
            };
        }
        var w = way();
        var furthest = Math.max.apply(null, w.path.map(function(key) {
            return keys.indexOf(key);
        }));
        return {
            reachable: keys.filter(function(key) {
                return w.path.indexOf(key) >= 0 || isViewed(key);
            }),
            skipped: keys.filter(function(key, index) {
                return w.path.indexOf(key) < 0 && (w.ended || index < furthest);
            }),
            ended: w.ended,
            path: w.path
        };
    };

    var report = function(nav) {
        if (!api) {
            return;
        }
        var mark = 0;
        var max = 0;
        pages.forEach(function(page) {
            if (nav.skipped.indexOf(page.key) >= 0) {
                return;
            }
            page.questions.forEach(function(qkey) {
                max += questions[qkey].mark;
                if (isFinished(qkey)) {
                    mark += state.answers[qkey].f * questions[qkey].mark;
                }
            });
        });
        if (max > 0) {
            api.LMSSetValue('cmi.core.score.min', '0');
            api.LMSSetValue('cmi.core.score.max', '100');
            api.LMSSetValue('cmi.core.score.raw', String(Math.round(mark * 100 / max)));
        }
        api.LMSSetValue('cmi.core.lesson_status', nav.ended ? 'completed' : 'incomplete');
        api.LMSSetValue('cmi.core.lesson_location', state.current || '');
        // SCORM 1.2 allows 4096 characters; long texts are left out so that progress and answers are kept.
        var saved = JSON.stringify({v: state.viewed, a: state.answers, c: state.current, t: state.texts});
        textsTooLong = false;
        if (saved.length > 4000) {
            textsTooLong = Object.keys(state.texts).length > 0;
            saved = JSON.stringify({v: state.viewed, a: state.answers, c: state.current});
        }
        if (saved.length <= 4000) {
            api.LMSSetValue('cmi.suspend_data', saved);
        }
        api.LMSCommit('');
    };

    // Free text blocks: the text is kept in the saved data of the LMS and, as a copy, in the browser.
    var storageKey = function(key) {
        return 'mod_learningunit:' + (data.title || '') + ':' + key;
    };
    var setupTextentry = function(box) {
        var key = box.getAttribute('data-key');
        var field = box.querySelector('textarea');
        var print = box.querySelector('.lu-printtext');
        var info = box.querySelector('.lu-textstatus');
        if (!key || !field) {
            return;
        }
        var text = typeof state.texts[key] === 'string' ? state.texts[key] : '';
        if (text === '') {
            try {
                text = window.localStorage.getItem(storageKey(key)) || '';
            } catch (e) {
                text = '';
            }
        }
        field.value = text;
        print.textContent = text;
        var timer = 0;
        var store = function() {
            var value = field.value;
            print.textContent = value;
            if (value === '') {
                delete state.texts[key];
            } else {
                state.texts[key] = value;
            }
            try {
                window.localStorage.setItem(storageKey(key), value);
            } catch (e) {
                // Without browser storage the text is only kept by the LMS.
            }
            report(navigation());
            var message = api ? str['textentry:scormsaved'] : '';
            info.textContent = textsTooLong ? str['textentry:scormtoolong'] : message;
        };
        field.addEventListener('input', function() {
            print.textContent = field.value;
            window.clearTimeout(timer);
            timer = window.setTimeout(store, 1500);
        });
        field.addEventListener('change', function() {
            window.clearTimeout(timer);
            store();
        });
    };

    // Questions.
    var element = function(tag, attrs, html) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function(name) {
            node.setAttribute(name, attrs[name]);
        });
        if (html !== undefined) {
            node.innerHTML = html;
        }
        return node;
    };
    var escapeRegExp = function(text) {
        return text.replace(/[.+?^${}()|[\]\\]/g, '\\$&');
    };

    // Same rules as qtype_gapfill: alternatives with |, !…! allows an empty gap, regular expressions unless disabled.
    var gapMatches = function(q, value, pattern) {
        var decode = function(text) {
            var area = document.createElement('textarea');
            area.innerHTML = text;
            return area.value;
        };
        pattern = decode(pattern);
        value = decode(value);
        if (/^!.*!$/.test(pattern) && value === '') {
            return true;
        }
        var flags = q.casesensitive ? 'u' : 'iu';
        if (q.disableregex) {
            return pattern.split('|').some(function(part) {
                return q.casesensitive ? part.trim() === value : part.trim().toLowerCase() === value.toLowerCase();
            });
        }
        try {
            if (pattern.indexOf('|') > 0) {
                return new RegExp('(^|[^\\p{L}\\p{N}_])(' + pattern + ')($|[^\\p{L}\\p{N}_])', flags).test(value);
            }
            return new RegExp('^(?:' + pattern + ')$', flags).test(value);
        } catch (e) {
            return pattern.split('|').some(function(part) {
                return part.trim().toLowerCase() === value.toLowerCase();
            });
        }
    };

    // Same wildcard rule as qtype_shortanswer: * stands for any text.
    var wildcardMatches = function(pattern, value, usecase) {
        var regex = '^' + pattern.split('*').map(escapeRegExp).join('.*') + '$';
        return new RegExp(regex, usecase ? 'u' : 'iu').test(value);
    };

    // Result of one field of a cloze question (qtype_multianswer): fraction and feedback.
    var clozeField = function(gap, value) {
        var match = null;
        if (value === '' || value === null || value === undefined) {
            return {f: 0, fb: ''};
        }
        if (gap.kind === 'select') {
            match = gap.answers[parseInt(value, 10)] || null;
        } else if (gap.kind === 'number') {
            var number = parseFloat(String(value).replace(',', '.'));
            match = gap.answers.filter(function(answer) {
                return answer.any || (!isNaN(number) && number >= answer.min && number <= answer.max);
            })[0] || null;
        } else {
            match = gap.answers.filter(function(answer) {
                return wildcardMatches(answer.pattern, value, gap.usecase);
            })[0] || null;
            if (gap.usecase && (!match || match.fraction < 1)) {
                var caseonly = gap.answers.some(function(answer) {
                    return answer.fraction >= 1 && wildcardMatches(answer.pattern, value, false);
                });
                if (caseonly) {
                    return {f: match ? match.fraction : 0, fb: '', hint: str['worksheet:checkcase']};
                }
            }
        }
        return match ? {f: match.fraction, fb: match.feedback} : {f: 0, fb: ''};
    };

    // Results of all fields of a cloze or word bank question for the given response.
    var fieldResults = function(q, response) {
        return q.gaps.map(function(gap, index) {
            var value = response[index];
            if (q.type === 'ddwtos') {
                return {f: value !== null && value !== undefined && value === gap.right ? 1 : 0, fb: ''};
            }
            return clozeField(gap, value);
        });
    };

    // Marks every field green or red and shows its feedback after it.
    var markFields = function(q, box, response) {
        var results = fieldResults(q, response);
        box.querySelectorAll('[data-field]').forEach(function(field) {
            var result = results[parseInt(field.getAttribute('data-field'), 10)];
            if (!result) {
                return;
            }
            var right = result.f >= 0.99999;
            field.classList.add(right ? 'lu-fieldright' : 'lu-fieldwrong');
            var mark = element('span', {'class': 'lu-fieldmark ' + (right ? 'lu-fieldright' : 'lu-fieldwrong')});
            var icon = element('span', {'aria-hidden': 'true'});
            icon.textContent = right ? '\u2713' : '\u2717';
            mark.appendChild(icon);
            var label = element('span', {'class': 'lu-sr'});
            label.textContent = right ? str.scormcorrect : str.scormwrong;
            mark.appendChild(label);
            if (result.fb) {
                mark.appendChild(element('span', {'class': 'lu-fieldfeedback'}, result.fb));
            } else if (result.hint) {
                var hint = element('span', {'class': 'lu-fieldfeedback'});
                hint.textContent = result.hint;
                mark.appendChild(hint);
            }
            field.parentNode.insertBefore(mark, field.nextSibling);
        });
    };

    // Cloze and word bank: the response is one value per field; fields are weighted with their marks.
    var gradeFields = function(q, box) {
        var values = [];
        var any = false;
        box.querySelectorAll('[data-field]').forEach(function(field) {
            var value;
            if (q.type === 'ddwtos') {
                var word = field.getAttribute('data-word');
                value = word === null || word === '' ? null : parseInt(word, 10);
            } else {
                value = field.value.trim();
            }
            values[parseInt(field.getAttribute('data-field'), 10)] = value;
            if (value !== null && value !== '') {
                any = true;
            }
        });
        if (!any) {
            return null;
        }
        var total = 0;
        var weights = 0;
        fieldResults(q, values).forEach(function(result, index) {
            var weight = q.type === 'ddwtos' ? 1 : (q.gaps[index].mark || 1);
            total += weight * result.f;
            weights += weight;
        });
        return {f: weights ? Math.max(0, Math.min(1, total / weights)) : 0, r: values, fb: ''};
    };

    var grade = function(q, box) {
        var feedback = '';
        var fraction = 0;
        var response = null;
        if (q.type === 'truefalse') {
            var checked = box.querySelector('input:checked');
            if (!checked) {
                return null;
            }
            response = checked.value === '1';
            fraction = response === q.right ? 1 : 0;
            feedback = response ? q.feedbacktrue : q.feedbackfalse;
        } else if (q.type === 'multichoice') {
            var selected = [];
            box.querySelectorAll('input').forEach(function(input, index) {
                if (input.checked) {
                    selected.push(index);
                }
            });
            if (!selected.length) {
                return null;
            }
            response = selected;
            selected.forEach(function(index) {
                fraction += q.answers[index].fraction;
                feedback += q.answers[index].feedback;
            });
            fraction = Math.max(0, Math.min(1, fraction));
        } else if (q.type === 'shortanswer' || q.type === 'numerical') {
            var value = box.querySelector('input').value.trim();
            if (value === '') {
                return null;
            }
            response = value;
            var match = q.answers.filter(function(answer) {
                if (q.type === 'numerical') {
                    var number = parseFloat(value.replace(',', '.'));
                    return answer.any || (!isNaN(number) && number >= answer.min && number <= answer.max);
                }
                var pattern = '^' + answer.pattern.split('*').map(escapeRegExp).join('.*') + '$';
                return new RegExp(pattern, q.usecase ? '' : 'i').test(value);
            })[0];
            if (match) {
                fraction = match.fraction;
                feedback = match.feedback;
            }
        } else if (q.type === 'gapfill') {
            var given = [];
            var filled = false;
            box.querySelectorAll('.lu-gapfield').forEach(function(field) {
                given.push(field.value.trim());
                if (field.value.trim() !== '') {
                    filled = true;
                }
            });
            if (!filled) {
                return null;
            }
            response = given;
            var used = [];
            var correct = 0;
            q.gaps.forEach(function(pattern, index) {
                var value = given[index] || '';
                // With "no duplicates" the same answer only counts once.
                if (q.noduplicates && value !== '' && used.indexOf(value.toLowerCase()) >= 0) {
                    return;
                }
                if (gapMatches(q, value, pattern)) {
                    correct++;
                    used.push(value.toLowerCase());
                }
            });
            fraction = q.gaps.length ? correct / q.gaps.length : 0;
        } else if (q.type === 'multianswer' || q.type === 'ddwtos') {
            return gradeFields(q, box);
        } else if (q.type === 'match') {
            var right = 0;
            response = [];
            var complete = true;
            box.querySelectorAll('select').forEach(function(select, index) {
                response.push(select.value);
                if (select.value === '') {
                    complete = false;
                }
                if (parseInt(select.value, 10) === q.stems[index].right) {
                    right++;
                }
            });
            if (!complete) {
                return null;
            }
            fraction = q.stems.length ? right / q.stems.length : 0;
        }
        return {f: fraction, r: response, fb: feedback};
    };

    var showResult = function(q, box, result) {
        box.querySelectorAll('input, select, button').forEach(function(input) {
            input.disabled = true;
        });
        box.querySelector('.lu-check').hidden = true;
        var verdict = result.f >= 0.99999 ? str.scormcorrect : (result.f > 0 ? str.scormpartial : str.scormwrong);
        var cls = result.f >= 0.99999 ? 'lu-correct' : (result.f > 0 ? 'lu-partial' : 'lu-wrong');
        var out = box.querySelector('.lu-feedback');
        out.className = 'lu-feedback ' + cls;
        out.innerHTML = '<strong></strong>' + (result.fb || '') + (q.general || '');
        out.querySelector('strong').textContent = verdict;
        if ((q.type === 'multianswer' || q.type === 'ddwtos') && !box.querySelector('.lu-fieldmark')) {
            markFields(q, box, result.r);
        }
    };

    var restore = function(q, box, result) {
        if (q.type === 'truefalse') {
            box.querySelector('input[value="' + (result.r ? '1' : '0') + '"]').checked = true;
        } else if (q.type === 'multichoice') {
            box.querySelectorAll('input').forEach(function(input, index) {
                input.checked = result.r.indexOf(index) >= 0;
            });
        } else if (q.type === 'match') {
            box.querySelectorAll('select').forEach(function(select, index) {
                select.value = result.r[index];
            });
        } else if (q.type === 'gapfill') {
            box.querySelectorAll('.lu-gapfield').forEach(function(field, index) {
                field.value = result.r[index] || '';
            });
        } else if (q.type === 'multianswer') {
            box.querySelectorAll('[data-field]').forEach(function(field) {
                var value = result.r[parseInt(field.getAttribute('data-field'), 10)];
                field.value = value === null || value === undefined ? '' : value;
            });
        } else if (q.type === 'ddwtos') {
            box.querySelectorAll('[data-field]').forEach(function(field) {
                var value = result.r[parseInt(field.getAttribute('data-field'), 10)];
                if (value !== null && value !== undefined && q.words[value]) {
                    placeWord(q, box, field, value);
                }
            });
        } else {
            box.querySelector('input').value = result.r;
        }
    };

    // Fields of a cloze question: text input, number input or drop-down list.
    var renderCloze = function(q, qkey, text) {
        text.innerHTML = q.text.replace(/\[\[LUGAP_(\d+)\]\]/g, '<span class="lu-gap" data-gap="$1"></span>');
        text.querySelectorAll('.lu-gap').forEach(function(span) {
            var number = parseInt(span.getAttribute('data-gap'), 10);
            var index = -1;
            q.gaps.forEach(function(gap, position) {
                if (gap.n === number) {
                    index = position;
                }
            });
            if (index < 0) {
                return;
            }
            var gap = q.gaps[index];
            var label = str.scormgap.replace('{$a}', String(index + 1));
            var field;
            if (gap.kind === 'select') {
                field = element('select', {'class': 'lu-gapfield', name: 'lu-' + qkey + '-' + index, 'aria-label': label});
                field.appendChild(element('option', {value: ''}));
                gap.answers.forEach(function(answer, position) {
                    var option = element('option', {value: String(position)});
                    option.textContent = answer.text;
                    field.appendChild(option);
                });
            } else {
                var longest = 4;
                gap.answers.forEach(function(answer) {
                    if (answer.fraction >= 1 && answer.pattern) {
                        longest = Math.max(longest, answer.pattern.length + 2);
                    }
                });
                field = element('input', {
                    type: 'text',
                    'class': 'lu-gapfield',
                    name: 'lu-' + qkey + '-' + index,
                    size: String(Math.min(30, longest)),
                    autocomplete: 'off',
                    inputmode: gap.kind === 'number' ? 'decimal' : 'text',
                    'aria-label': label
                });
            }
            field.setAttribute('data-field', String(index));
            span.appendChild(field);
        });
    };

    // Puts a word of the word bank into a gap; a word that is not reusable leaves the bank.
    var placeWord = function(q, box, gap, index) {
        var old = gap.getAttribute('data-word');
        if (old !== null && old !== '') {
            var back = box.querySelector('.lu-word[data-word="' + old + '"]');
            if (back) {
                back.hidden = false;
            }
        }
        if (index === null) {
            gap.removeAttribute('data-word');
            gap.textContent = '\u00a0';
            gap.classList.remove('lu-filled');
            return;
        }
        gap.setAttribute('data-word', String(index));
        gap.textContent = q.words[index].text;
        gap.classList.add('lu-filled');
        if (!q.words[index].infinite) {
            var chip = box.querySelector('.lu-word[data-word="' + index + '"]');
            if (chip) {
                chip.hidden = true;
            }
        }
    };

    // Word bank: drag a word into a gap, or click a word and then a gap. Clicking a filled gap empties it.
    var renderWordbank = function(q, qkey, box, text) {
        var selected = null;
        var bank = element('div', {'class': 'lu-wordbank', role: 'group', 'aria-label': str.scormwordbank});
        var hint = element('p', {'class': 'lu-wordbankhint'});
        hint.textContent = str.scormwordbankhint;
        var order = q.words.map(function(word, index) {
            return index;
        }).sort(function(a, b) {
            return q.words[a].text.localeCompare(q.words[b].text);
        });
        var select = function(chip) {
            box.querySelectorAll('.lu-word').forEach(function(other) {
                other.setAttribute('aria-pressed', other === chip ? 'true' : 'false');
            });
            selected = chip ? parseInt(chip.getAttribute('data-word'), 10) : null;
        };
        var finished = function() {
            return isFinished(qkey);
        };
        order.forEach(function(index) {
            var chip = element('button', {
                type: 'button',
                'class': 'lu-word',
                draggable: 'true',
                'data-word': String(index),
                'aria-pressed': 'false'
            });
            chip.textContent = q.words[index].text;
            chip.addEventListener('click', function() {
                if (!finished()) {
                    select(selected === index ? null : chip);
                }
            });
            chip.addEventListener('dragstart', function(event) {
                event.dataTransfer.setData('text/plain', String(index));
                event.dataTransfer.effectAllowed = 'copyMove';
            });
            bank.appendChild(chip);
        });
        text.innerHTML = q.text.replace(/\[\[LUGAP_(\d+)\]\]/g, '<span class="lu-gap" data-gap="$1"></span>');
        text.querySelectorAll('.lu-gap').forEach(function(span) {
            var index = parseInt(span.getAttribute('data-gap'), 10) - 1;
            if (!q.gaps[index]) {
                return;
            }
            var gap = element('button', {
                type: 'button',
                'class': 'lu-dropgap',
                'data-field': String(index),
                'aria-label': str.scormgap.replace('{$a}', String(index + 1))
            });
            gap.textContent = '\u00a0';
            var fits = function(word) {
                return q.words[word] && q.words[word].group === q.gaps[index].group;
            };
            gap.addEventListener('click', function() {
                if (finished()) {
                    return;
                }
                if (selected !== null && fits(selected)) {
                    placeWord(q, box, gap, selected);
                    select(null);
                } else if (gap.getAttribute('data-word') !== null) {
                    placeWord(q, box, gap, null);
                }
            });
            gap.addEventListener('dragover', function(event) {
                if (!finished()) {
                    event.preventDefault();
                }
            });
            gap.addEventListener('drop', function(event) {
                event.preventDefault();
                var word = parseInt(event.dataTransfer.getData('text/plain'), 10);
                if (!finished() && !isNaN(word) && fits(word)) {
                    placeWord(q, box, gap, word);
                    select(null);
                }
            });
            span.appendChild(gap);
        });
        box.appendChild(hint);
        box.appendChild(bank);
    };

    var renderQuestion = function(box) {
        var qkey = box.getAttribute('data-question');
        var q = questions[qkey];
        if (!q) {
            return;
        }
        var text = element('div', {'class': 'lu-qtext'}, q.text);
        if (q.type === 'gapfill') {
            text.innerHTML = q.text.replace(/\[\[LUGAP_(\d+)\]\]/g, '<span class="lu-gap" data-gap="$1"></span>');
            text.querySelectorAll('.lu-gap').forEach(function(span) {
                var index = parseInt(span.getAttribute('data-gap'), 10);
                var field;
                var label = str.scormgap.replace('{$a}', String(index));
                if (q.display === 'select') {
                    field = element('select', {'class': 'lu-gapfield', name: 'lu-' + qkey + '-' + index, 'aria-label': label});
                    field.appendChild(element('option', {value: ''}));
                    q.options.forEach(function(option) {
                        var node = element('option', {value: option});
                        node.textContent = option;
                        field.appendChild(node);
                    });
                } else {
                    var size = Math.max(4, Math.min(30, (q.gaps[index - 1] || '').split('|')[0].length + 2));
                    field = element('input', {
                        type: 'text',
                        'class': 'lu-gapfield',
                        name: 'lu-' + qkey + '-' + index,
                        size: String(size),
                        autocomplete: 'off',
                        'aria-label': label
                    });
                }
                span.appendChild(field);
            });
        }
        if (q.type === 'multianswer') {
            renderCloze(q, qkey, text);
        }
        if (q.type === 'ddwtos') {
            renderWordbank(q, qkey, box, text);
        }
        box.appendChild(text);
        var answers = element('div', {'class': 'lu-answers'});
        var name = 'lu-' + qkey;
        if (q.type === 'truefalse') {
            [[str.scormtrue, '1'], [str.scormfalse, '0']].forEach(function(option) {
                var label = element('label');
                label.appendChild(element('input', {type: 'radio', name: name, id: name + '-' + option[1], value: option[1]}));
                label.appendChild(document.createTextNode(' ' + option[0]));
                answers.appendChild(label);
            });
        } else if (q.type === 'multichoice') {
            q.answers.forEach(function(answer, index) {
                var label = element('label');
                label.appendChild(element('input', {
                    type: q.single ? 'radio' : 'checkbox',
                    name: name,
                    id: name + '-' + index,
                    value: String(index)
                }));
                label.appendChild(element('span', {'class': 'lu-answertext'}, answer.text));
                answers.appendChild(label);
            });
        } else if (q.type === 'shortanswer' || q.type === 'numerical') {
            answers.appendChild(element('input', {
                type: 'text',
                name: name,
                id: name + '-answer',
                'aria-label': str.scormyouranswer,
                inputmode: q.type === 'numerical' ? 'decimal' : 'text'
            }));
        } else if (q.type === 'match') {
            q.stems.forEach(function(stem, index) {
                var row = element('div', {'class': 'lu-matchrow'});
                var text = element('div', {'class': 'lu-stem'}, stem.text);
                var select = element('select', {'aria-label': text.textContent, name: name + '-' + index, id: name + '-' + index});
                select.appendChild(element('option', {value: ''}, ''));
                select.options[0].textContent = str.scormchoose;
                q.choices.forEach(function(choice) {
                    var option = element('option', {value: String(choice.id)});
                    option.textContent = choice.text;
                    select.appendChild(option);
                });
                row.appendChild(text);
                row.appendChild(select);
                answers.appendChild(row);
            });
        }
        box.appendChild(answers);
        var button = element('button', {type: 'button', 'class': 'lu-check'});
        button.textContent = str.scormcheck;
        box.appendChild(button);
        box.appendChild(element('div', {'class': 'lu-feedback', 'aria-live': 'polite'}));

        if (isFinished(qkey)) {
            restore(q, box, state.answers[qkey]);
            showResult(q, box, state.answers[qkey]);
        }
        button.addEventListener('click', function() {
            var result = grade(q, box);
            if (!result) {
                return;
            }
            state.answers[qkey] = result;
            showResult(q, box, result);
            update();
        });
    };

    // Pages, table of contents and buttons.
    var toc = document.querySelector('.lu-toc');
    var prev = document.querySelector('.lu-prev');
    var next = document.querySelector('.lu-next');
    var status = document.querySelector('.lu-status');
    var counter = document.querySelector('.lu-counter');
    var toggle = document.querySelector('.lu-toctoggle');
    prev.textContent = str.scormprevious;
    next.textContent = str.scormnext;
    toggle.textContent = str.tableofcontents;
    // On small screens the table of contents opens with a button.
    var toggleToc = function(open) {
        document.querySelector('.lu-sidebar').classList.toggle('lu-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    };
    toggle.addEventListener('click', function() {
        toggleToc(toggle.getAttribute('aria-expanded') !== 'true');
    });

    var show = function(key) {
        state.current = key;
        if (!isViewed(key)) {
            state.viewed.push(key);
        }
        document.querySelectorAll('.lu-page').forEach(function(section) {
            section.hidden = section.getAttribute('data-page') !== key;
        });
        window.scrollTo(0, 0);
        update();
    };

    var update = function() {
        var nav = navigation();
        var current = state.current;
        var page = pageByKey(current);

        toc.innerHTML = '';
        var list = element('ol', {'class': 'lu-toclist'});
        pages.forEach(function(entry, index) {
            var stateclass = 'lu-state-open';
            var statetext = '';
            if (entry.key === current) {
                stateclass = 'lu-state-current';
            } else if (nav.skipped.indexOf(entry.key) >= 0) {
                stateclass = 'lu-state-skipped';
                statetext = str.scormskipped;
            } else if (nav.reachable.indexOf(entry.key) < 0) {
                stateclass = 'lu-state-locked';
                statetext = str.scormlocked;
            } else if (isViewed(entry.key)) {
                stateclass = 'lu-state-done';
            }
            var item = element('li', {'class': 'lu-tocitem ' + stateclass});
            var inner;
            if (entry.key !== current && nav.reachable.indexOf(entry.key) >= 0) {
                inner = element('a', {href: '#' + entry.key});
                inner.addEventListener('click', function(event) {
                    event.preventDefault();
                    toggleToc(false);
                    show(entry.key);
                });
            } else {
                inner = element('span', entry.key === current ? {'aria-current': 'page'} : {});
            }
            var number = element('span', {'class': 'lu-tocnumber', 'aria-hidden': 'true'});
            number.textContent = String(index + 1);
            var title = element('span', {'class': 'lu-toctitle'});
            title.textContent = entry.title;
            inner.appendChild(number);
            inner.appendChild(title);
            if (statetext) {
                var hint = element('span', {'class': 'lu-tochint'});
                hint.textContent = statetext;
                inner.appendChild(hint);
            }
            item.appendChild(inner);
            list.appendChild(item);
        });
        toc.appendChild(list);
        counter.textContent = str.scormpageof.replace('{$a->page}', String(keys.indexOf(current) + 1))
            .replace('{$a->count}', String(keys.length));

        var relevant = keys.filter(function(key) {
            return nav.skipped.indexOf(key) < 0;
        });
        var viewed = relevant.filter(isViewed).length;
        var percent = relevant.length ? Math.round(viewed * 100 / relevant.length) : 0;
        document.querySelector('.lu-progressbar').style.width = percent + '%';
        document.querySelector('.lu-progress').setAttribute('aria-valuenow', String(percent));

        var path = nav.path;
        var index = path.indexOf(current);
        var before = data.navigation === 'guided' && index > 0 ? path[index - 1] : keys[keys.indexOf(current) - 1];
        prev.hidden = !before;
        prev.onclick = function() {
            show(before);
        };

        var target = null;
        if (page) {
            target = data.navigation === 'free' ? nextInOrder(current) : (blocks(page) ? null : successor(page));
        }
        status.textContent = '';
        if (target === 'end') {
            next.hidden = true;
            status.textContent = nav.ended ? str.scormend : '';
        } else if (target === null) {
            next.hidden = false;
            next.disabled = true;
            status.textContent = str.scormlocked;
        } else {
            next.hidden = false;
            next.disabled = false;
            next.onclick = function() {
                show(target);
            };
        }
        report(nav);
    };

    document.querySelectorAll('.lu-question[data-question]').forEach(function(box) {
        try {
            renderQuestion(box);
        } catch (error) {
            showError(error);
        }
    });
    document.querySelectorAll('.lu-textentry[data-key]').forEach(setupTextentry);
    document.querySelectorAll('.lu-print').forEach(function(button) {
        button.addEventListener('click', function() {
            window.print();
        });
    });
    window.addEventListener('beforeunload', function() {
        if (api) {
            api.LMSFinish('');
            api = null;
        }
    });
    if (keys.indexOf(state.current) < 0) {
        state.current = keys[0] || null;
    }
    if (state.current) {
        try {
            show(state.current);
        } catch (error) {
            showError(error);
        }
    } else {
        showError('no pages in package');
    }
})();
