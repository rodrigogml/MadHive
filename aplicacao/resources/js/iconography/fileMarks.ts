import { createLucideIcon } from '@lucide/vue'

function mark(name: string, d: string) {
  return createLucideIcon({ name, node: [['path', { d }]] })
}

const letterS = 'M4 1Q4 0 2 0T0 1.8c0 2.5 4 1 4 3.4Q4 7 2 7t-2-1'

/** Desenhos locais em grade de 24 px. As letras usam traçados para dispensar fontes externas. */
export const fileMarks = {
  Markdown: mark('mh-markdown', 'M2 18V6l5 7 5-7v12M19 6v12m-3-4 3 4 3-4'),
  VueMark: mark('mh-vue', 'M2 4h5l5 9 5-9h5L12 21z'),
  XmlMark: mark('mh-xml', 'm7 5-5 7 5 7M17 5l5 7-5 7M10 9l4 6m0-6-4 6'),
  Elephant: mark('mh-elephant', 'M7 17v4h4v-6h5v4a2 2 0 0 0 4 0v-9c0-5-3-7-8-7-5.5 0-9 2-9 7v6a1 1 0 0 0 1 1h3ZM12 4c-8 0-6 10-2 8l2-2V7M16 9h.1'),
  PythonMark: mark('mh-python', 'M12 7H6a4 4 0 0 0-4 4v2a4 4 0 0 0 4 4m1-10V5a3 3 0 0 1 3-3h4a3 3 0 0 1 3 3v4a3 3 0 0 1-3 3h-4a3 3 0 0 0-3 3v4a3 3 0 0 0 3 3h4a3 3 0 0 0 3-3v-2m-5 0h6a4 4 0 0 0 4-4v-2a4 4 0 0 0-4-4M10 4.7h.1m3.8 14.6h.1'),
  KotlinMark: mark('mh-kotlin', 'M3 3h18l-9 9 9 9H3zM3 13 13 3M3 21l9-9'),
  CMark: mark('mh-c', 'M21 7 12 2 3 7v10l9 5 9-5M15 9a4.5 4.5 0 1 0 0 6'),
  CppMark: mark('mh-cpp', 'M10 6a6.2 6.2 0 1 0 0 12m1-6h4m-2-2v4m5-2h4m-2-2v4'),
  SharpMark: mark('mh-sharp', 'M10 6a6.2 6.2 0 1 0 0 12m5-12-3 12m8-12-3 12m-5-8h10m-11 4h10'),
  GoMark: mark('mh-go', 'M2 9h3m-4 3h3m-2 3h2m9-6a4 4 0 0 0-6 3v1a3.5 3.5 0 0 0 7-1h-3m5 0a3.25 4 0 1 0 6.5 0 3.25 4 0 1 0-6.5 0'),
  DartMark: mark('mh-dart', 'm2 10 8-8 10 3 2 14-3 3-14-2zm8-8 12 17M2 10l17 12'),
  GraphMark: mark('mh-graph', 'm12 2 9 5v10l-9 5-9-5V7zM12 2 3 17h18z'),
  PowerMark: mark('mh-power', 'M5 4h17l-3 16H2zM9 8l4 4-5 4m5 0h3'),
  BatchMark: mark('mh-batch', 'M2 4h20v16H2zM2 8h20m-15 3 3 3-3 3m6-6 3 3-3 3'),
  JsMark: createLucideIcon({ name: 'mh-js', node: [
    ['path', { d: 'M1 0h3v5q0 2-2 2T0 5', transform: 'translate(12 10.5) scale(1.46 1.86) translate(-5.2 -3.5)', 'stroke-width': 1.47 }],
    ['path', { d: letterS, transform: 'translate(12 10.5) scale(1.46 1.86) translate(1.2 -3.5)', 'stroke-width': 1.47 }],
    ['path', { d: 'M5 21h14' }],
  ] }),
  TsMark: createLucideIcon({ name: 'mh-ts', node: [
    ['path', { d: 'M0 0h4M2 0v7', transform: 'translate(12 13.5) scale(1.46 1.86) translate(-5.2 -3.5)', 'stroke-width': 1.47 }],
    ['path', { d: letterS, transform: 'translate(12 13.5) scale(1.46 1.86) translate(1.2 -3.5)', 'stroke-width': 1.47 }],
    ['path', { d: 'M4 3h16' }],
  ] }),
  RustMark: createLucideIcon({ name: 'mh-rust', node: [
    ['circle', { cx: 12, cy: 12, r: 8.4 }],
    ['path', { d: 'M12 1v2m0 18v2M1 12h2m18 0h2M4 4l1.6 1.6M18.4 18.4 20 20M4 20l1.6-1.6M18.4 5.6 20 4' }],
    ['path', { d: 'M0 7V0h2a2 2 0 1 1 0 4H0m2 0 2 3', transform: 'translate(12 12) scale(1.28 1.15) translate(-2 -3.5)', 'stroke-width': 1.5 }],
  ] }),
  QueryMark: createLucideIcon({ name: 'mh-query', node: [
    ['ellipse', { cx: 10, cy: 6, rx: 7.5, ry: 3 }],
    ['path', { d: 'M2.5 6v11q0 3 7.5 3m7.5-14v3m-15 2q0 3 7.5 3m3-1 3 3-3 3m5 0h4' }],
  ] }),
}
