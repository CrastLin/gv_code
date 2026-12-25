'use strict';

/**
 * 为成语题库生成占位 SVG 字图（以文本渲染汉字，可被 OCR 识别，仅用于联调）。
 * 默认浅色纸底 + 深色墨色 + 多字体/字色变化，便于前端 transparentTilePaper 透明化后融入场景。
 *
 * 用法：
 *   node make-placeholders.js
 *   node make-placeholders.js --input=idioms.common.json
 *   node make-placeholders.js --input=/path/to/idioms.json --out=/path/to/public/idioms
 */

const { mkdirSync, readFileSync, writeFileSync } = require('node:fs');
const { dirname, join, resolve } = require('node:path');

const ROOT = join(__dirname, '..');

const PALETTES = [
  { paper: '#f7f2e8', ink: '#2a2622', accent: '#d9c7a7' },
  { paper: '#eef4f8', ink: '#1f4e5f', accent: '#b8ccd6' },
  { paper: '#f8efec', ink: '#7a2e22', accent: '#e0c5ba' },
  { paper: '#eff6ef', ink: '#2f5d3a', accent: '#c3d8c5' },
  { paper: '#f3f1f8', ink: '#3a3163', accent: '#cbc5e0' },
  { paper: '#f8f4ea', ink: '#5b3a1f', accent: '#e3d3b3' },
];
const FONTS = [
  "KaiTi, STKaiti, 'Noto Serif SC', serif",
  "'STFangsong', FangSong, KaiTi, serif",
  "'STSong', SimSun, KaiTi, serif",
  "'Microsoft YaHei', KaiTi, sans-serif",
];

/** 由字符串生成稳定的伪随机序列，保证同一输入每次生成的图一致。 */
function seeded(seedText) {
  let state = 2166136261 >>> 0;
  for (const char of seedText) {
    state ^= char.codePointAt(0);
    state = Math.imul(state, 16777619) >>> 0;
  }

  return (max) => {
    state = (Math.imul(state, 1664525) + 1013904223) >>> 0;
    return Math.floor((state / 0x100000000) * max);
  };
}

function svgFor(character, seedText) {
  const rnd = seeded(seedText);
  const pal = PALETTES[rnd(PALETTES.length)];
  const font = FONTS[rnd(FONTS.length)];
  const fontSize = 70 + rnd(10);
  const dy = -3 + rnd(7);
  const strokes = Array.from({ length: 4 }, () => {
    const x1 = 6 + rnd(108);
    const y1 = 6 + rnd(108);
    return `<path d="M${x1} ${y1} q${rnd(50) - 25} ${rnd(50) - 25} ${rnd(56)} ${rnd(34) - 17}" stroke="${pal.accent}" stroke-width="${1 + rnd(2)}" fill="none" stroke-linecap="round" opacity="0.65"/>`;
  }).join('');
  const rotate = (rnd(17) - 8) + '.' + rnd(9);

  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120" width="120" height="120" role="img" aria-label="占位字图">
  <rect width="120" height="120" rx="10" fill="${pal.paper}"/>
  ${strokes}
  <g transform="rotate(${rotate} 60 60)">
    <text x="60" y="${60 + dy}" text-anchor="middle" dominant-baseline="central" font-family="${font}" font-size="${fontSize}" fill="${pal.ink}">${character}</text>
  </g>
  <rect x="0.5" y="0.5" width="119" height="119" rx="10" fill="none" stroke="${pal.accent}"/>
</svg>
`;
}

function optionValue(name, fallback) {
  const prefix = `--${name}=`;
  const arg = process.argv.slice(2).find((item) => item.startsWith(prefix));
  return arg ? arg.slice(prefix.length) : fallback;
}

function main() {
  const inputPath = resolve(optionValue('input', join(__dirname, 'idioms.sample.json')));
  const outRoot = resolve(optionValue('out', join(ROOT, 'assets', 'idioms')));
  const source = JSON.parse(readFileSync(inputPath, 'utf8'));
  let count = 0;
  source.idioms.forEach((entry) => {
    const characters = Array.from(entry.idiom);
    entry.images.forEach((image, index) => {
      const target = join(outRoot, image);
      mkdirSync(dirname(target), { recursive: true });
      writeFileSync(target, svgFor(characters[index], image), 'utf8');
      count += 1;
    });
  });
  console.log(`[OK] 已生成 ${count} 个占位 SVG 到 ${outRoot}`);
}

if (require.main === module) {
  main();
}

module.exports = { svgFor };
