'use strict';

// Optional offline static check using an already-installed web-tree-sitter and PHP grammar.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const [moduleFile, runtimeWasm, phpGrammar, output] = process.argv.slice(2);
if (!output) throw new Error('Expected <parser module> <runtime wasm> <PHP grammar wasm> <result.json>');
const { Parser, Language } = require(path.resolve(moduleFile));
const code = path.resolve(__dirname, '..');

function phpFiles(root) {
    return fs.readdirSync(root, { withFileTypes: true }).flatMap(entry => {
        const file = path.join(root, entry.name);
        if (entry.isDirectory()) return phpFiles(file);
        return entry.isFile() && entry.name.endsWith('.php') ? [file] : [];
    });
}

function positions(node, found = []) {
    if (node.isError || node.isMissing) {
        found.push({ kind: node.type, row: node.startPosition.row + 1, column: node.startPosition.column + 1 });
        if (node.isError) return found;
    }
    for (const child of node.children) if (child.hasError || child.isMissing) positions(child, found);
    return found;
}

async function run() {
    await Parser.init({ locateFile: () => path.resolve(runtimeWasm) });
    const grammar = await Language.load(path.resolve(phpGrammar));
    const parser = new Parser();
    parser.setLanguage(grammar);
    for (const [example, expectError] of [['<?php echo 1;', false], ['<?php function ( {', true]]) {
        const tree = parser.parse(example);
        if (!tree || tree.rootNode.hasError !== expectError) throw new Error('PHP parser control failed.');
        tree.delete();
    }
    const results = [];
    const files = phpFiles(code).sort();
    for (const filename of files) {
        const bytes = fs.readFileSync(filename);
        const original = bytes.toString('utf8');
        const relative = path.relative(code, filename).replaceAll(path.sep, '/');
        // PhET's large HTML payload contains literal "<?xml" in JavaScript. With
        // short_open_tag=Off that is HTML, although this generic grammar treats it as PHP.
        // Narrow this handling to the known single wrapper and prove there is no
        // subsequent executable opening tag before omitting the HTML payload.
        const boundary = original.indexOf('?>');
        const wrapperOnly = relative.startsWith('source/simulators/phet/') &&
            original.startsWith('<?php') && boundary > 0 && boundary < 512 &&
            /^\s*<!doctype html>/i.test(original.slice(boundary + 2, boundary + 100)) &&
            !/<\?(?:php(?=\s|$)|=)/i.test(original.slice(boundary + 2));
        const source = wrapperOnly ? original.slice(0, boundary + 2) : original;
        const tree = parser.parse((offset) => source.slice(offset, offset + 8192));
        if (!tree) throw new Error('PHP grammar failed to parse ' + path.relative(code, filename));
        const errors = tree.rootNode.hasError ? positions(tree.rootNode) : [];
        results.push({
            file: relative,
            scope: wrapperOnly ? 'PHP wrapper; payload contains no further executable PHP start tags' : 'mixed file',
            sha256: crypto.createHash('sha256').update(bytes).digest('hex'),
            result: tree.rootNode.hasError ? 'FAIL' : 'PASS',
            errors
        });
        tree.delete();
    }
    parser.delete();
    fs.writeFileSync(output, JSON.stringify({
        method: 'Static tree-sitter PHP grammar; mixed PHP and HTML parsing. Embedded JS/CSS semantics and PHP runtime behavior are outside this check.',
        utc: new Date().toISOString(), grammarSha256: crypto.createHash('sha256').update(fs.readFileSync(phpGrammar)).digest('hex'),
        compiler: process.version, results
    }, null, 2));
    const failures = results.filter(r => r.result === 'FAIL');
    console.log((results.length - failures.length) + '/' + results.length + ' PHP files parsed.');
    for (const item of failures) console.log(item.file, item.errors);
    if (failures.length) process.exitCode = 1;
}

run().catch(error => { console.error(error.message); process.exitCode = 1; });
