import { scanMatches } from './editorSearchScan.ts'

self.onmessage = ({ data }: MessageEvent<Parameters<typeof scanMatches>>) => {
  self.postMessage(scanMatches(...data))
}
