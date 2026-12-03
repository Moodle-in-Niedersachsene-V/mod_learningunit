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
    var state = {viewed: [], answers: {}, current: keys[0] || null};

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
        var saved = JSON.stringify({v: state.viewed, a: state.answers, c: state.current});
        if (saved.length <= 4000) {
            api.LMSSetValue('cmi.suspend_data', saved);
        }
        api.LMSCommit('');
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
        var verdict = result.f >= 0.99999 ? str.scormcorrect : (result.f > 0 ? str.scormpartial : str.scormwrong);
        var cls = result.f >= 0.99999 ? 'lu-correct' : (result.f > 0 ? 'lu-partial' : 'lu-wrong');
        var out = box.querySelector('.lu-feedback');
        out.className = 'lu-feedback ' + cls;
        out.innerHTML = '<strong></strong>' + (result.fb || '') + (q.general || '');
        out.querySelector('strong').textContent = verdict;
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
        } else {
            box.querySelector('input').value = result.r;
        }
    };

    var renderQuestion = function(box) {
        var qkey = box.getAttribute('data-question');
        var q = questions[qkey];
        if (!q) {
            return;
        }
        box.appendChild(element('div', {'class': 'lu-qtext'}, q.text));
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
    prev.textContent = str.scormprevious;
    next.textContent = str.scormnext;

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
        var list = element('ol');
        pages.forEach(function(entry) {
            var item = element('li');
            // The numbers come from the ordered list.
            var label = entry.title;
            if (entry.key === current) {
                item.className = 'lu-current';
                item.appendChild(element('span', {'aria-current': 'page'})).textContent = label;
            } else if (nav.reachable.indexOf(entry.key) >= 0) {
                var link = element('a', {href: '#' + entry.key});
                link.textContent = label;
                link.addEventListener('click', function(event) {
                    event.preventDefault();
                    show(entry.key);
                });
                item.appendChild(link);
            } else {
                item.className = nav.skipped.indexOf(entry.key) >= 0 ? 'lu-skipped' : 'lu-locked';
                var span = item.appendChild(element('span'));
                span.textContent = label + ' (' + (item.className === 'lu-skipped' ? str.scormskipped : str.scormlocked) + ')';
            }
            if (isViewed(entry.key) && entry.key !== current) {
                item.className += ' lu-viewed';
            }
            list.appendChild(item);
        });
        toc.appendChild(element('h2', {}, '')).textContent = str.tableofcontents;
        toc.appendChild(list);

        var relevant = keys.filter(function(key) {
            return nav.skipped.indexOf(key) < 0;
        });
        var viewed = relevant.filter(isViewed).length;
        document.querySelector('.lu-progressbar').style.width = (relevant.length ? viewed * 100 / relevant.length : 0) + '%';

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
