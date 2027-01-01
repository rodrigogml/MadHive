export type SequenceEntry = { hash: string; subject: string; message: string }
export type SequenceStep = SequenceEntry & {
  step: 'pick' | 'edit' | 'drop' | 'squash' | 'fixup' | 'split'
  paths: string[]
  second: string
}

/** Desloca somente correções com um único destino anterior. Preserva a ordem dos complementos do mesmo commit. */
export function arrangeFixups(items: SequenceStep[]) {
  const result: SequenceStep[] = []
  const end = new Map<string, string>()
  let moved = 0
  for (const item of items) {
    const match = /^(fixup|squash)! (.+)$/.exec(item.subject)
    const targets = match && item.step === 'pick'
      ? result.filter(entry => (entry.step === 'pick' || entry.step === 'edit') &&
        (entry.subject === match[2] || (/^[0-9a-f]{7,64}$/.test(match[2]) && entry.hash.startsWith(match[2]))))
      : []
    if (!match || targets.length !== 1) {
      result.push(item)
      continue
    }
    const hash = targets[0].hash
    const after = result.findIndex(entry => entry.hash === (end.get(hash) ?? hash))
    result.splice(after + 1, 0, { ...item, step: match[1] === 'fixup' ? 'fixup' : 'squash' })
    end.set(hash, item.hash)
    moved++
  }
  return { items: result, moved }
}

export function sequencePayload(items: SequenceStep[]) {
  return items.map(({ hash, step, paths, message, second }) => ({
    hash, step,
    ...(step === 'edit' || step === 'split' ? { message } : {}),
    ...(step === 'split' ? { paths, second } : {}),
  }))
}
