const escaped = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }
const decoded = {
  '&amp;': '&',
  '&lt;': '<',
  '&gt;': '>',
  '&quot;': '"',
  '&apos;': "'",
  '&#39;': "'",
  '&#039;': "'",
  '&#91;': '[',
  '&#93;': ']',
  '&#58;': ':',
  '&#64;': '@',
  '&nbsp;': ' ',
}

// SMF stores preprocessed BBCode and turns line breaks into <br>.
// Decode one layer so a literal "&lt;" or "<br>" survives editing.
export function editableBbcode(value) {
  return value.replace(
    /<br\s*\/?>|&(?:amp|lt|gt|quot|apos|nbsp|#0?39|#91|#93|#58|#64);/gi,
    token => decoded[token.toLowerCase()] ?? '\n',
  )
}

// The forum's post form escapes plain text before it calls preparsecode.
export function messageForSmf(value) {
  return value.replace(/[&<>"']/g, character => escaped[character])
}
