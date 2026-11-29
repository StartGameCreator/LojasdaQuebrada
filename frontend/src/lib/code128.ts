/**
 * Code 128 (subconjunto B: ASCII 32-126) em SVG, sem dependências.
 * Cada padrão = larguras alternadas barra/espaço/barra/espaço/barra/espaço (o de parada tem 7 posições).
 */
const PATTERNS: string[] = [
  '212222', '222122', '222221', '121223', '121322', '131222',
  '122213', '122312', '132212', '221213', '221312', '231212',
  '112232', '122132', '122231', '113222', '123122', '123221',
  '223211', '221132', '221231', '213212', '223112', '312131',
  '311222', '321122', '321221', '312212', '322112', '322211',
  '212123', '212321', '232121', '111323', '131123', '131321',
  '112313', '132113', '132311', '211313', '231113', '231311',
  '112133', '112331', '132131', '113123', '113321', '133121',
  '313121', '211331', '231131', '213113', '213311', '213131',
  '311123', '311321', '331121', '312113', '312311', '332111',
  '314111', '221411', '431111', '111224', '111422', '121124',
  '121421', '141122', '141221', '112214', '112412', '122114',
  '122411', '142112', '142211', '241211', '221114', '413111',
  '241112', '134111', '111242', '121142', '121241', '114212',
  '124112', '124211', '411212', '421112', '421211', '212141',
  '214121', '412121', '111143', '111341', '131141', '114113',
  '114311', '411113', '411311', '113141', '114131', '311141',
  '411131', '211412', '211214', '211232', '2331112',
];

const START_B = 104;
const STOP = 106;

export interface Code128 {
  /** Larguras em módulos, alternando barra, espaço, barra… (começa sempre por barra). */
  widths: number[];
  modules: number;
}

export function encodeCode128B(text: string): Code128 {
  const codes: number[] = [START_B];
  for (const ch of text) {
    const v = ch.charCodeAt(0) - 32;
    if (v < 0 || v > 94) throw new Error(`Caractere inválido para Code 128 B: "${ch}"`);
    codes.push(v);
  }
  const checksum = codes.reduce((sum, code, i) => sum + code * (i === 0 ? 1 : i), 0) % 103;
  codes.push(checksum, STOP);

  const widths = codes.flatMap((c) => PATTERNS[c].split('').map(Number));
  return { widths, modules: widths.reduce((a, b) => a + b, 0) };
}

/** Caminho SVG (apenas as barras) para usar dentro de <svg viewBox="0 0 modules 1">. */
export function code128Path(code: Code128): string {
  let x = 10; // zona de silêncio de 10 módulos
  let d = '';
  code.widths.forEach((w, i) => {
    if (i % 2 === 0) d += `M${x} 0h${w}v1h-${w}z`;
    x += w;
  });
  return d;
}

/** Largura total do viewBox, incluindo as zonas de silêncio. */
export const code128ViewWidth = (code: Code128) => code.modules + 20;
