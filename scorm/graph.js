/**
 * Interactive graphs of learning units (mod_learningunit), in Moodle, in the print view and in the SCORM player.
 *
 * The server renders a figure with the settings as JSON. This script loads JSXGraph and draws a function with
 * sliders, a line through two points with a slope triangle, or points. Terms are read by a small parser of
 * our own (same grammar as classes/local/graph.php); they are never run as code.
 *
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
(function() {
    'use strict';

    var FUNCTIONS = ['sqrt', 'sin', 'cos', 'tan', 'abs', 'exp', 'ln', 'log'];

    /**
     * Name of a function or pi at the start of a text.
     *
     * @param {string} text Rest of the term.
     * @returns {string|undefined}
     */
    var startsWithName = function(text) {
        return FUNCTIONS.concat(['pi']).filter(function(candidate) {
            return text.indexOf(candidate) === 0;
        })[0];
    };

    /**
     * Splits a term into tokens.
     *
     * @param {string} term Normalised term.
     * @param {string[]} parameters Names of the sliders.
     * @returns {Array} Tokens [type, value].
     */
    var tokenise = function(term, parameters) {
        var tokens = [];
        var i = 0;
        while (i < term.length) {
            var rest = term.slice(i);
            var number = /^[0-9]+(?:[.,][0-9]+)?/.exec(rest);
            if (number) {
                tokens.push(['num', parseFloat(number[0].replace(',', '.'))]);
                i += number[0].length;
                continue;
            }
            var char = term.charAt(i);
            if (/[a-z]/i.test(char)) {
                var name = startsWithName(rest);
                if (name) {
                    tokens.push(name === 'pi' ? ['num', Math.PI] : ['fn', name]);
                    i += name.length;
                    continue;
                }
                if (char === 'x' || parameters.indexOf(char) >= 0) {
                    tokens.push(['var', char]);
                } else if (char === 'e') {
                    tokens.push(['num', Math.E]);
                } else {
                    throw new Error('name');
                }
                i++;
                continue;
            }
            if ('+-*/^'.indexOf(char) >= 0) {
                tokens.push(['op', char]);
            } else if (char === '(' || char === ')') {
                tokens.push([char, char]);
            } else {
                throw new Error('char');
            }
            i++;
        }
        return tokens;
    };

    /**
     * Parses a term into a tree.
     *
     * @param {string} term Normalised term.
     * @param {string[]} parameters Names of the sliders.
     * @returns {Array} Tree.
     */
    var parse = function(term, parameters) {
        var tokens = tokenise(term, parameters);
        var position = 0;
        var peek = function() {
            return tokens[position];
        };
        var isop = function(token, ops) {
            return token && token[0] === 'op' && ops.indexOf(token[1]) >= 0;
        };
        var sum, product, unary, power, atom;
        atom = function() {
            var token = tokens[position++];
            if (!token) {
                throw new Error('end');
            }
            if (token[0] === 'num' || token[0] === 'var') {
                return token;
            }
            if (token[0] === 'fn') {
                if (!peek() || peek()[0] !== '(') {
                    throw new Error('fn');
                }
                return ['fn', token[1], atom()];
            }
            if (token[0] === '(') {
                var node = sum();
                var close = tokens[position++];
                if (!close || close[0] !== ')') {
                    throw new Error('bracket');
                }
                return node;
            }
            throw new Error('token');
        };
        power = function() {
            var base = atom();
            if (isop(peek(), ['^'])) {
                position++;
                return ['op', '^', base, unary()];
            }
            return base;
        };
        unary = function() {
            if (isop(peek(), ['+', '-'])) {
                var sign = tokens[position++][1];
                var operand = unary();
                return sign === '-' ? ['neg', operand] : operand;
            }
            return power();
        };
        product = function() {
            var node = unary();
            while (peek()) {
                if (isop(peek(), ['*', '/'])) {
                    var op = tokens[position++][1];
                    node = ['op', op, node, unary()];
                } else if (['num', 'var', 'fn', '('].indexOf(peek()[0]) >= 0) {
                    node = ['op', '*', node, power()];
                } else {
                    break;
                }
            }
            return node;
        };
        sum = function() {
            var node = product();
            while (isop(peek(), ['+', '-'])) {
                var op = tokens[position++][1];
                node = ['op', op, node, product()];
            }
            return node;
        };
        var tree = sum();
        if (position < tokens.length) {
            throw new Error('rest');
        }
        return tree;
    };

    /**
     * Value of a function.
     *
     * @param {string} name Name of the function.
     * @param {number} value Argument.
     * @returns {number}
     */
    var callFunction = function(name, value) {
        var functions = {
            sqrt: function(v) {
                return v < 0 ? NaN : Math.sqrt(v);
            },
            sin: Math.sin,
            cos: Math.cos,
            tan: Math.tan,
            abs: Math.abs,
            exp: Math.exp,
            ln: function(v) {
                return v <= 0 ? NaN : Math.log(v);
            },
            log: function(v) {
                return v <= 0 ? NaN : Math.log(v) / Math.LN10;
            }
        };
        return Object.prototype.hasOwnProperty.call(functions, name) ? functions[name](value) : NaN;
    };

    /**
     * Value of an operation.
     *
     * @param {string} op Operator.
     * @param {number} left Left operand.
     * @param {number} right Right operand.
     * @returns {number}
     */
    var operate = function(op, left, right) {
        if (op === '+') {
            return left + right;
        }
        if (op === '-') {
            return left - right;
        }
        if (op === '*') {
            return left * right;
        }
        if (op === '/') {
            return right === 0 ? NaN : left / right;
        }
        if (op === '^') {
            if (left < 0 && Math.floor(right) !== right) {
                return NaN;
            }
            var value = Math.pow(left, right);
            return isFinite(value) ? value : NaN;
        }
        return NaN;
    };

    /**
     * Value of a tree.
     *
     * @param {Array} node Tree.
     * @param {Object} values Values of x and the parameters.
     * @returns {number} NaN where the term is not defined.
     */
    var evaluate = function(node, values) {
        if (node[0] === 'num') {
            return node[1];
        }
        if (node[0] === 'var') {
            return Object.prototype.hasOwnProperty.call(values, node[1]) ? values[node[1]] : NaN;
        }
        if (node[0] === 'neg') {
            return -evaluate(node[1], values);
        }
        if (node[0] === 'fn') {
            return callFunction(node[1], evaluate(node[2], values));
        }
        return operate(node[1], evaluate(node[2], values), evaluate(node[3], values));
    };

    /**
     * Formats a number with at most two decimals and the decimal sign of the language.
     *
     * @param {number} value Number.
     * @param {string} decsep Decimal sign.
     * @returns {string}
     */
    var format = function(value, decsep) {
        var rounded = Math.round(value * 100) / 100;
        if (Object.is(rounded, -0)) {
            rounded = 0;
        }
        return String(rounded).replace('.', decsep).replace('-', '−');
    };

    /**
     * The term with the current slider values: a*(x-d)^2+e becomes 2·(x − 1)² + 3.
     *
     * @param {string} term Normalised term.
     * @param {Object} values Values of the parameters.
     * @param {string} decsep Decimal sign.
     * @returns {string}
     */
    var substitute = function(term, values, decsep) {
        var text = term.replace(/sqrt|sin|cos|tan|abs|exp|ln|log|pi|[a-z]/g, function(name) {
            if (name.length > 1 || name === 'x' || !Object.prototype.hasOwnProperty.call(values, name)) {
                return name;
            }
            var number = format(values[name], decsep);
            return values[name] < 0 ? '(' + number + ')' : number;
        });
        return text.replace(/\^2(?![0-9])/g, '²').replace(/\^3(?![0-9])/g, '³')
            .replace(/\*/g, '·').replace(/-/g, ' − ').replace(/\+/g, ' + ')
            .replace(/\(\s−\s/g, '(−').replace(/^\s−\s/, '−')
            .replace(/\s−\s\(−([0-9,.]+)\)/g, ' + $1').replace(/\s\+\s\(−([0-9,.]+)\)/g, ' − $1');
    };

    /**
     * Creates an element.
     *
     * @param {string} tag Tag name.
     * @param {string} className Classes.
     * @returns {HTMLElement}
     */
    var element = function(tag, className) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        return node;
    };

    var counter = 0;

    /**
     * Draws one graph.
     *
     * @param {HTMLElement} root The figure with class lu-graph.
     * @param {Object} JXG JSXGraph.
     */
    var draw = function(root, JXG) {
        var cfg, str;
        try {
            cfg = JSON.parse(root.getAttribute('data-graph'));
            str = JSON.parse(root.getAttribute('data-strings') || '{}');
        } catch (e) {
            return;
        }
        var decsep = root.getAttribute('data-decsep') || '.';
        var isstatic = root.getAttribute('data-static') === '1';
        counter++;
        var box = element('div', 'lu-graph-board jxgbox');
        box.id = 'lu-graph-board-' + counter;
        box.setAttribute('role', 'img');
        box.setAttribute('aria-label', cfg.caption || str.boardlabel);
        var output = element('div', 'lu-graph-equation');
        output.setAttribute('aria-live', 'polite');
        var controls = element('div', 'lu-graph-sliders');
        var caption = root.querySelector('figcaption');
        root.insertBefore(box, caption);
        root.insertBefore(output, caption);
        if (!isstatic) {
            root.insertBefore(controls, caption);
        }

        var board = JXG.JSXGraph.initBoard(box.id, {
            boundingbox: [cfg.xmin, cfg.ymax, cfg.xmax, cfg.ymin],
            axis: true,
            grid: !!cfg.grid,
            showCopyright: false,
            showNavigation: false,
            keepAspectRatio: false,
            pan: {enabled: false},
            zoom: {enabled: false},
            showInfobox: !isstatic
        });

        if (cfg.template === 'function') {
            var values = {};
            cfg.sliders.forEach(function(slider) {
                values[slider.name] = slider.value;
            });
            var names = cfg.sliders.map(function(slider) {
                return slider.name;
            });
            var tree;
            var compare = null;
            try {
                tree = parse(cfg.term, names);
                compare = cfg.compare ? parse(cfg.compare, []) : null;
            } catch (e) {
                return;
            }
            if (compare) {
                board.create('functiongraph', [function(x) {
                    return evaluate(compare, {x: x});
                }], {strokeColor: '#888888', dash: 2, strokeWidth: 2, highlight: false});
            }
            board.create('functiongraph', [function(x) {
                var scope = Object.assign({}, values, {x: x});
                return evaluate(tree, scope);
            }], {strokeColor: '#0f6cbf', strokeWidth: 3, highlight: false});
            var show = function() {
                output.textContent = 'f(x) = ' + substitute(cfg.term, values, decsep);
            };
            cfg.sliders.forEach(function(slider) {
                var row = element('label', 'lu-graph-slider');
                var name = element('span', 'lu-graph-slidername');
                name.textContent = slider.name + ' =';
                var input = element('input', '');
                input.type = 'range';
                input.min = slider.min;
                input.max = slider.max;
                input.step = slider.step;
                input.value = slider.value;
                var number = element('output', 'lu-graph-slidervalue');
                number.textContent = format(slider.value, decsep);
                input.addEventListener('input', function() {
                    values[slider.name] = parseFloat(input.value);
                    number.textContent = format(values[slider.name], decsep);
                    board.update();
                    show();
                });
                row.appendChild(name);
                row.appendChild(input);
                row.appendChild(number);
                controls.appendChild(row);
            });
            show();
            return;
        }

        var attributes = {
            snapToGrid: true,
            snapSizeX: 1,
            snapSizeY: 1,
            fixed: isstatic || (cfg.template === 'points' && !cfg.draggable),
            size: 4,
            strokeColor: '#b02a37',
            fillColor: '#b02a37'
        };
        var points = cfg.points.map(function(point) {
            return board.create('point', [point.x, point.y], Object.assign({name: point.name}, attributes));
        });

        if (cfg.template === 'line' && points.length >= 2) {
            var a = points[0];
            var b = points[1];
            board.create('line', [a, b], {strokeColor: '#0f6cbf', strokeWidth: 3, highlight: false});
            var corner = board.create('point', [function() {
                return b.X();
            }, function() {
                return a.Y();
            }], {visible: false});
            board.create('segment', [a, corner], {strokeColor: '#198754', dash: 2, highlight: false});
            board.create('segment', [corner, b], {strokeColor: '#198754', dash: 2, highlight: false});
            board.create('text', [function() {
                return (a.X() + b.X()) / 2;
            }, function() {
                return a.Y();
            }, function() {
                return 'Δx = ' + format(b.X() - a.X(), decsep);
            }], {anchorX: 'middle', anchorY: 'top', color: '#198754'});
            board.create('text', [function() {
                return b.X();
            }, function() {
                return (a.Y() + b.Y()) / 2;
            }, function() {
                return ' Δy = ' + format(b.Y() - a.Y(), decsep);
            }], {anchorX: 'left', color: '#198754'});
            var line = function() {
                var dx = b.X() - a.X();
                var dy = b.Y() - a.Y();
                if (Math.abs(dx) < 1e-9) {
                    output.textContent = str.vertical.replace('{x}', format(a.X(), decsep));
                    return;
                }
                var m = dy / dx;
                var n = a.Y() - m * a.X();
                var slope = format(dy, decsep) + '/' + format(dx, decsep);
                var equation = 'y = ' + format(m, decsep) + 'x' + (Math.abs(n) < 1e-9 ? ''
                    : (n < 0 ? ' − ' : ' + ') + format(Math.abs(n), decsep));
                output.textContent = '';
                [str.slope.replace('{m}', slope + ' = ' + format(m, decsep)), equation].forEach(function(text) {
                    var row = element('div', '');
                    row.textContent = text;
                    output.appendChild(row);
                });
            };
            a.on('drag', line);
            b.on('drag', line);
            line();
            return;
        }

        var list = function() {
            output.textContent = str.coordinates + ' ' + points.map(function(point) {
                return point.name + '(' + format(point.X(), decsep) + ' | ' + format(point.Y(), decsep) + ')';
            }).join(', ');
        };
        points.forEach(function(point) {
            point.on('drag', list);
        });
        list();
    };

    /**
     * Loads JSXGraph: through RequireJS in Moodle, as a plain script in the SCORM player.
     *
     * @param {string} library Address of jsxgraphcore.js.
     * @param {Function} done Called with JXG.
     */
    var load = function(library, done) {
        if (window.JXG && window.JXG.JSXGraph) {
            done(window.JXG);
            return;
        }
        if (typeof window.require === 'function' && typeof window.define === 'function' && window.define.amd) {
            window.require([library], function(JXG) {
                done(JXG || window.JXG);
            });
            return;
        }
        var script = document.createElement('script');
        script.src = library;
        script.onload = function() {
            done(window.JXG);
        };
        document.head.appendChild(script);
    };

    var init = function() {
        var graphs = Array.prototype.slice.call(document.querySelectorAll('.lu-graph:not([data-ready])'));
        if (!graphs.length) {
            return;
        }
        graphs.forEach(function(root) {
            root.setAttribute('data-ready', '1');
        });
        load(graphs[0].getAttribute('data-library'), function(JXG) {
            if (!JXG) {
                return;
            }
            graphs.forEach(function(root) {
                draw(root, JXG);
            });
        });
    };

    window.luGraphParse = parse;
    window.luGraphEvaluate = evaluate;
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
