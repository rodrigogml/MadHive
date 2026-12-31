import type { Range } from '@codemirror/state'
import { Decoration, EditorView, ViewPlugin, WidgetType } from '@codemirror/view'
import { lineEnding } from './editorLineEndings.ts'

class LineBreak extends WidgetType {
  readonly type: string
  constructor(type: string) {
    super()
    this.type = type
  }
  eq(other: LineBreak) { return this.type === other.type }
  toDOM() {
    const mark = document.createElement('span')
    mark.setAttribute('aria-hidden', 'true')
    mark.dataset.mark = this.type
    return mark
  }
}

const marks = new Map([
  [' ', 'SPACE'], ['\t', 'TAB'], ['\u00a0', 'NBSP'], ['\u200b', 'ZWSP'],
].map(([key, type]) => [key, Decoration.mark({ attributes: { 'data-mark': type } })]))

/** As marcas são apenas visuais e acompanham a janela de texto renderizada pelo editor. */
function visibleMarks(view: EditorView) {
  const result: Range<Decoration>[] = []
  const { doc } = view.state
  for (const { from, to } of view.visibleRanges) {
    const text = doc.sliceString(from, to)
    let line = doc.lineAt(from).number
    for (const match of text.matchAll(/[ \t\u00a0\u200b\n]/g)) {
      const position = from + match.index
      const mark = marks.get(match[0])
      if (mark) result.push(mark.range(position, position + 1))
      else {
        const type = lineEnding(view.state, line++)
        if (type) result.push(Decoration.widget({ widget: new LineBreak(type), side: 1 }).range(position))
      }
    }
  }
  return Decoration.set(result)
}

export const editorMarks = ViewPlugin.define(view => ({
  decorations: visibleMarks(view),
  update(change) {
    if (change.docChanged || change.viewportChanged) this.decorations = visibleMarks(change.view)
  },
}), { decorations: plugin => plugin.decorations })
