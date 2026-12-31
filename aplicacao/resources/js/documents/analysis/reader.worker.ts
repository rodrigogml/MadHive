import { analyzeSource } from './analyze.ts'

self.onmessage = ({ data }: MessageEvent<{ text: string; language: string }>) => {
  self.postMessage(analyzeSource(data.text, data.language))
}
