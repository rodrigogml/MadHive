import { snippetCompletion, type Completion } from '@codemirror/autocomplete'
import { readerLanguage } from './analysis/language.ts'

export function writingLanguage(name: string) {
  return readerLanguage(name) ?? (/\.sql$/i.test(name) ? 'sql' : 'text')
}

const js = 'async await break case catch class const continue debugger default delete do else export extends false finally for function if import in instanceof let new null of return static super switch this throw true try typeof undefined var void while yield'
const ts = js + ' abstract any as boolean declare enum implements interface keyof namespace never number private protected public readonly string type unknown'
const keywords: Record<string, string> = {
  javascript: js, typescript: ts, jsx: js, tsx: ts,
  java: 'abstract boolean break byte case catch char class continue default do double else enum extends false final finally float for if implements import instanceof int interface long native new null package private protected public record return short static strictfp super switch synchronized this throw throws transient true try var void volatile while',
  php: 'abstract array as break case catch class clone const continue declare default do echo else elseif enum extends false final finally fn for foreach function global if implements include include_once instanceof interface namespace new null private protected public readonly require require_once return static switch throw trait true try use while yield',
  python: 'and as assert async await break class continue def del elif else except False finally for from global if import in is lambda None nonlocal not or pass raise return True try while with yield',
  cpp: 'alignas auto bool break case catch char class const constexpr continue default delete do double else enum false float for if include int long namespace new noexcept nullptr override private protected public return short signed sizeof static struct switch template this throw true try typedef typename union unsigned using virtual void while',
  rust: 'as async await break const continue crate dyn else enum extern false fn for if impl in let loop match mod move mut pub ref return self Self static struct super trait true type unsafe use where while',
  sql: 'ALTER AND AS ASC BEGIN BETWEEN BY CASE COMMIT CREATE DELETE DESC DISTINCT DROP ELSE END EXISTS FALSE FROM GROUP HAVING IN INNER INSERT INTO IS JOIN LEFT LIMIT LIKE NOT NULL OFFSET ON OR ORDER OUTER RIGHT ROLLBACK SELECT SET TABLE THEN TRUE UNION UPDATE VALUES WHEN WHERE',
  css: 'align-items background background-color border border-radius box-shadow box-sizing color content cursor display flex flex-direction font font-family font-size font-weight gap grid grid-template-columns height justify-content line-height margin max-width min-height opacity overflow padding position text-align transform transition width z-index absolute auto block center column fixed hidden inline none relative row solid transparent',
  json: 'true false null', jsonl: 'true false null', yaml: 'true false null',
}
const htmlTags = 'a article aside body button code div fieldset footer form h1 h2 head header html img input label li link main meta nav ol option p pre script section select span strong style table tbody td textarea th thead title tr ul'
const htmlAttributes = 'alt aria-label class disabled for height hidden href id lang name placeholder required role src style target title type value width'
const html = new Set(['html', 'vue', 'jsx', 'tsx'])
export const markup = new Set([...html, 'svg', 'xml', 'xsd'])

export function languageWords(language: string, before: string) {
  let list = keywords[language]
  if (html.has(language)) {
    if (/<\/?[\w-]*$/.test(before)) list = htmlTags
    else if (/<[\w:-]+\s[^<>]*$/.test(before)) list = htmlAttributes
    else if (!list) list = htmlTags + ' ' + htmlAttributes
  }
  return list ? list.split(' ') : []
}

// As tabulações dos modelos representam níveis do recuo configurado na aba.
// Campos de mesmo nome são editados em conjunto pelo CodeMirror.
function model(label: string, template: string) {
  return snippetCompletion(template, { label, type: 'snippet', detail: 'Modelo', boost: 8 })
}

const conditional = [
  model('if', 'if (#{condição}) {\n\t#{}\n}'),
  model('ife', 'if (#{condição}) {\n\t#{}\n} else {\n\t#{}\n}'),
  model('while', 'while (#{condição}) {\n\t#{}\n}'),
]
const switchBlock = model('switch', 'switch (#{valor}) {\n\tcase #{caso}:\n\t\t#{}\n\t\tbreak;\n\tdefault:\n\t\tbreak;\n}')
const braces = [...conditional, switchBlock, model('class', 'class #{Nome} {\n\t#{}\n}')]
const forInt = model('for', 'for (int #{i} = 0; #{i} < #{limite}; #{i}++) {\n\t#{}\n}')
const contract = model('interface', 'interface #{Nome} {\n\t#{}\n}')
const method = model('method', 'public #{void} #{nome}(#{}) {\n\t#{}\n}')
const jsModels = [
  ...braces,
  model('for', 'for (let #{i} = 0; #{i} < #{limite}; #{i}++) {\n\t#{}\n}'),
  model('foreach', 'for (const #{item} of #{itens}) {\n\t#{}\n}'),
  model('try', 'try {\n\t#{}\n} catch (#{erro}) {\n\t#{}\n}'),
  model('tryf', 'try {\n\t#{}\n} catch (#{erro}) {\n\t#{}\n} finally {\n\t#{}\n}'),
  model('function', 'function #{nome}(#{}) {\n\t#{}\n}'),
  model('method', '#{nome}(#{}) {\n\t#{}\n}'),
]
const tsModels = [...jsModels, contract]
const element = model('tag', '<#{tag}>#{}</#{tag}>')
const htmlModels = [element, model('div', '<div class="#{classe}">\n\t#{}\n</div>')]
const catalog: Record<string, Completion[]> = {
  javascript: jsModels, typescript: tsModels, jsx: [...jsModels, ...htmlModels], tsx: [...tsModels, ...htmlModels],
  java: [
    ...braces, forInt, contract, method,
    model('foreach', 'for (#{Tipo} #{item} : #{itens}) {\n\t#{}\n}'),
    model('try', 'try {\n\t#{}\n} catch (#{Exception} #{e}) {\n\t#{}\n}'),
    model('tryf', 'try {\n\t#{}\n} catch (#{Exception} #{e}) {\n\t#{}\n} finally {\n\t#{}\n}'),
    model('main', 'public static void main(String[] args) {\n\t#{}\n}'),
    model('sout', 'System.out.println(#{});'),
  ],
  php: [
    ...braces, contract,
    model('for', 'for ($#{i} = 0; $#{i} < $#{limite}; $#{i}++) {\n\t#{}\n}'),
    model('foreach', 'foreach ($#{itens} as $#{item}) {\n\t#{}\n}'),
    model('try', 'try {\n\t#{}\n} catch (#{Throwable} $#{e}) {\n\t#{}\n}'),
    model('tryf', 'try {\n\t#{}\n} catch (#{Throwable} $#{e}) {\n\t#{}\n} finally {\n\t#{}\n}'),
    model('method', 'public function #{nome}(#{}) {\n\t#{}\n}'),
    model('function', 'function #{nome}(#{}) {\n\t#{}\n}'),
  ],
  cpp: [
    ...conditional, switchBlock, forInt, model('class', 'class #{Nome} {\n\t#{}\n};'),
    model('main', 'int main() {\n\t#{}\n\treturn 0;\n}'),
  ],
  python: [
    model('if', 'if #{condição}:\n\t#{}'),
    model('ife', 'if #{condição}:\n\t#{}\nelse:\n\t#{}'),
    model('for', 'for #{item} in #{itens}:\n\t#{}'),
    model('while', 'while #{condição}:\n\t#{}'),
    model('def', 'def #{nome}(#{}):\n\t#{}'),
    model('class', 'class #{Nome}:\n\t#{}'),
    model('try', 'try:\n\t#{}\nexcept #{Exception} as #{erro}:\n\t#{}'),
    model('tryf', 'try:\n\t#{}\nexcept #{Exception} as #{erro}:\n\t#{}\nfinally:\n\t#{}'),
  ],
  rust: [
    model('fn', 'fn #{nome}(#{}) {\n\t#{}\n}'),
    model('for', 'for #{item} in #{itens} {\n\t#{}\n}'),
    model('if', 'if #{condição} {\n\t#{}\n}'),
    model('main', 'fn main() {\n\t#{}\n}'),
  ],
  html: htmlModels, vue: htmlModels, xml: [element], xsd: [element], svg: [element],
  css: [model('regra', '#{seletor} {\n\t#{propriedade}: #{valor};\n}')],
  sql: [
    model('select', 'SELECT #{colunas}\nFROM #{tabela}\nWHERE #{condição};'),
    model('update', 'UPDATE #{tabela}\nSET #{coluna} = #{valor}\nWHERE #{condição};'),
    model('join', 'INNER JOIN #{tabela} ON #{condição}'),
  ],
  markdown: [
    model('tabela', '| #{Coluna A} | #{Coluna B} |\n| --- | --- |\n| #{} | #{} |'),
    model('codigo', '```#{linguagem}\n#{}\n```'),
    model('link', '[#{texto}](#{endereço})'),
    model('imagem', '![#{descrição}](#{endereço})'),
    model('alerta', '> [!#{NOTE}]\n> #{}'),
  ],
}

export function languageModels(language: string) {
  return catalog[language] ?? []
}
