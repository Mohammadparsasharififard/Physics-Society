'use strict';
// Preserve the server-authored text around each expression, including its RTL direction.
const mathRoot = document.querySelector('.learn-math');
if (mathRoot && window.katex) {
  const walker = document.createTreeWalker(mathRoot, NodeFilter.SHOW_TEXT);
  const nodes = [];
  while (walker.nextNode()) if (walker.currentNode.data.includes('$')) nodes.push(walker.currentNode);
  for (const node of nodes) {
    const fragment = new DocumentFragment();
    const pattern = /(\$\$|\$)([\s\S]+?)\1/g;
    let cursor = 0;
    for (const match of node.data.matchAll(pattern)) {
      fragment.append(node.data.slice(cursor, match.index));
      const box = document.createElement('bdi');
      box.dir = 'ltr';
      try {
        katex.render(match[2], box, {output: 'mathml', displayMode: match[1] === '$$', trust: false, strict: false});
      } catch {
        box.textContent = match[2];
      }
      fragment.append(box);
      cursor = match.index + match[0].length;
    }
    fragment.append(node.data.slice(cursor));
    node.replaceWith(fragment);
  }
}
