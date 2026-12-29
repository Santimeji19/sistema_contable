const REGEX_EMOJI = /[\p{Extended_Pictographic}\u200D\uFE0F]/gu;
const REGEX_REFERENCIA = /^[A-Za-z0-9\-/.\s]+$/;

export function escaparHtml(texto) {
  return String(texto ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#39;');
}

export function contieneEmojis(texto) {
  return REGEX_EMOJI.test(String(texto || ''));
}

export function esReferenciaValida(texto) {
  return REGEX_REFERENCIA.test(String(texto || '').trim());
}

/** Aplica bloqueo en vivo a inputs de texto o referencia */
export function bloquearEmojisEnInputs(selector = 'input[type="text"], textarea') {
  document.querySelectorAll(selector).forEach((el) => {
    el.addEventListener('input', () => {
      if (REGEX_EMOJI.test(el.value)) {
        el.value = el.value.replace(REGEX_EMOJI, '');
      }
    });
  });
}