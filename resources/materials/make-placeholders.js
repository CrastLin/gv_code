'use strict';

/**
 * 为示例题库生成占位 SVG（以文本渲染汉字，可被 OCR 识别，仅用于联调）。
 *
 * 用法：node examples/materials/make-placeholders.js
 * 输出：examples/assets/<图片相对路径>
 */

const { mkdirSync, readFileSync, writeFileSync } = require('node:fs');
const { dirname, join } = require('node:path');

const ROOT = join(__dirname, '..');
const COLOR_SETS = [
  ['#f6f1e7', '#8a3324', '#d9c7a7'],
  ['#eef3f6', '#1f4e5f', '#b8ccd6'],
  ['#f7f0ec', '#5b3a29', '#e0cbb8'],
  ['#f1f5ee', '#2f5d3a', '#c3d4c5'],
];

/** 由字符串生成稳定的伪随机序列，保证同一输入每次生成的图一致。 */
function seeded(seedText) {
  let state = 0;
  for (const char of seedText) {
    state = (state * 31 + char.codePointAt(0)) >>> 0;
  }

  return (max) => {
    state = (state * 1664525 + 1013904223) >>> 0;
    return Math.floor((state / 0x100000000) * max);
  };
}

function svgFor(character, seedText) {
  const random = seeded(seedText);
  const [paper, ink, accent] = COLOR_SETS[random(COLOR_SETS.length)];
  const strokes = Array.from({ length: 5 }, () => {
    const x1 = random(120);
    const y1 = random(120);
    return `<path d="M${x1} ${y1} q${random(60) - 30} ${random(60) - 30} ${random(70)} ${random(40) - 20}" stroke="${accent}" stroke-width="${1 + random(3)}" fill="none" stroke-linecap="round" opacity="0.7"/>`;
  }).join('');
  const rotate = random(11) - 5;

  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120" width="120" height="120" role="img" aria-label="占位字图">
  <rect width="120" height="120" rx="10" fill="${paper}"/>
  ${strokes}
  <g transform="rotate(${rotate} 60 60)">
    <text x="60" y="60" text-anchor="middle" dominant-baseline="central" font-family="KaiTi, STKaiti, 'Noto Serif SC', serif" font-size="76" fill="${ink}">${character}</text>
  </g>
  <rect x="0.5" y="0.5" width="119" height="119" rx="10" fill="none" stroke="${accent}"/>
</svg>
`;
}

function main() {
  const source = JSON.parse(readFileSync(join(__dirname, 'idioms.sample.json'), 'utf8'));
  let count = 0;
  source.idioms.forEach((entry) => {
    const characters = Array.from(entry.idiom);
    entry.images.forEach((image, index) => {
      const target = join(ROOT, 'assets', 'idioms', image);
      mkdirSync(dirname(target), { recursive: true });
      writeFileSync(target, svgFor(characters[index], image), 'utf8');
      count += 1;
    });
  });
  console.log(`[OK] 已生成 ${count} 个占位 SVG 到 examples/assets`);
}

main();
