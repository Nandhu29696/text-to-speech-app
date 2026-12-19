const ENTITIES = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: ' ' };

function decodeEntities(s) {
  return s.replace(/&(#x[0-9a-f]+|#\d+|[a-z]+);/gi, (m, e) => {
    if (e[0] === '#') {
      const code = e[1].toLowerCase() === 'x' ? parseInt(e.slice(2), 16) : parseInt(e.slice(1), 10);
      return Number.isFinite(code) ? String.fromCodePoint(code) : m;
    }
    return ENTITIES[e.toLowerCase()] ?? m;
  });
}

/** Questions often contain HTML: strip tags/entities and tidy whitespace. */
export function cleanText(raw) {
  let text = String(raw ?? '');
  text = text.replace(/<br\s*\/?>|<\/p>|<\/li>|<\/div>/gi, '. ');
  text = text.replace(/<[^>]+>/g, '');            // inline tags like <b>
  text = decodeEntities(text);
  text = text.replace(/\s+/g, ' ');
  text = text.replace(/([.?!:;,])(\s*\.)+/g, '$1'); // "?." -> "?"
  return text.replace(/^[\s.]+/, '').trim();
}
