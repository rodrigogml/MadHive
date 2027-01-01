import { compareLines } from './editorDiff.ts'

self.onmessage = ({ data }: MessageEvent<[string, string]>) => {
  const result = compareLines(...data)
  self.postMessage(result, { transfer: [result.a.buffer, result.b.buffer] })
}
