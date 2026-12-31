import assert from 'node:assert/strict'
import { test } from 'node:test'
import { analyzeCode, codeParser } from '../../resources/js/documents/analysis/code.ts'
import { createLayout, outline, sourceView } from '../../resources/js/documents/analysis/layout.ts'

function formatted(text, language) {
  const { blocks, edits } = analyzeCode(text, language)
  const layout = createLayout(text, edits)
  const tree = outline(blocks)
  for (const edit of edits) {
    assert.match(text.slice(edit.from, edit.to) + edit.insert, /^[ \t\r\n]*$/)
  }
  for (const node of tree) {
    assert.ok(node.from >= 0 && node.from < node.to && node.to <= text.length)
    if (node.foldFrom !== undefined) {
      assert.ok(node.from <= node.foldFrom && node.foldFrom < node.foldTo && node.foldTo <= node.to)
    }
  }
  const again = analyzeCode(layout.text, language, codeParser(language).parse(layout.text))
  assert.equal(createLayout(layout.text, again.edits).text, layout.text)
  return { tree, kinds: tree.map(node => node.kind), layout, output: layout.text }
}

test('JavaScript reúne a condição do plano e recolhe if e else independentemente', () => {
  const text = 'if (\n  ativo &&\n  autorizado\n) { abrir() } else { avisar() }'
  const { output, tree, layout } = formatted(text, 'javascript')
  assert.equal(output, 'if (ativo && autorizado) {\n  abrir()\n} else {\n  avisar()\n}')
  assert.deepEqual(tree.map(node => [node.label, node.depth]), [['if (ativo && autorizado)', 0], ['else', 0]])
  const raw = sourceView(text, tree, [])
  const display = sourceView(text, tree, [], layout)
  assert.deepEqual(raw.folds.map(fold => text.slice(fold.from, fold.to)), [' abrir() ', ' avisar() '])
  assert.deepEqual(display.folds.map(fold => output.slice(fold.from, fold.to)), ['\n  abrir()\n', '\n  avisar()\n'])
  assert.equal(display.folds[1].start, output.indexOf('else'))
  assert.equal(layout.original(display.folds[1].start), text.indexOf('else'))
})

test('Condições longas quebram após operadores lógicos e títulos extensos são abreviados', () => {
  const text = 'if(usuarioEstaAutenticado&&perfilTemPermissaoDeLeitura||permissaoEspecialFoiConcedidaPeloAdministrador){abrir()}'
  const { output, tree } = formatted(text, 'javascript')
  assert.equal(output, 'if (\n  usuarioEstaAutenticado &&\n  perfilTemPermissaoDeLeitura ||\n  permissaoEspecialFoiConcedidaPeloAdministrador\n) {\n  abrir()\n}')
  assert.equal(tree[0].label.length, 90)
  assert.ok(tree[0].label.endsWith('…'))
})

test('JavaScript mantém deslocamentos UTF-16 e não confunde chaves em literais e comentários com blocos', () => {
  const text = '\uFEFFconst a="📁 }";/* { } */\nclass C{f(x){if(x){return /[{}]/;}else if(y){return ' +
    '\x60{ \${x+1} }\x60;}else{return "{  }";}}}\n// {\n// }'
  const { output, tree, kinds, layout } = formatted(text, 'javascript')
  assert.deepEqual(kinds, ['comment', 'class', 'method', 'if', 'elseif', 'else', 'comment'])
  assert.deepEqual(tree.slice(3, 6).map(branch => branch.parent), [2, 2, 2])
  assert.equal(tree[1].from, text.indexOf('class C'))
  assert.equal(tree[1].foldTo, text.indexOf('}\n//'))
  assert.equal(layout.display(tree[3].from), output.indexOf('if (x)'))
  for (const literal of ['\uFEFF', '"📁 }"', '/* { } */', '/[{}]/', '\x60{ \${x+1} }\x60', '"{  }"', '// {\n// }']) {
    assert.ok(output.includes(literal))
  }
})

test('JavaScript conserva quebras que separam instruções sem ponto e vírgula', () => {
  const text = 'function f(){return\n{ok:true}}\nif(ok)f()\nelse g()\nx\n++y\nexec()\nnext()'
  const { output, kinds } = formatted(text, 'javascript')
  assert.deepEqual(kinds, ['function', 'if', 'else'])
  assert.ok(output.includes('return\n  {'))
  assert.ok(output.endsWith('if (ok) f()\nelse g()\nx\n++y\nexec()\nnext()'))
})

test('JavaScript não combina dois sinais unários em um incremento ou decremento', () => {
  const { output } = formatted('const a=- -x;const b=+ +y;const c=!!valid;', 'javascript')
  assert.equal(output, 'const a = - -x;\nconst b = + +y;\nconst c = !!valid;')
})

test('JavaScript mantém a hierarquia de listas e o recuo de ramos com e sem chaves', () => {
  const text = 'const matriz=[[],[1,2]];if(a){ok();}\nelse {no()}\nif(b)\nconcluir()\nelse\nrepetir()'
  const { tree, output } = formatted(text, 'javascript')
  assert.deepEqual(tree.filter(node => node.kind === 'array').map(node => node.depth), [0, 1])
  assert.equal(tree[1].label, 'Lista')
  assert.equal(output, 'const matriz = [[], [1, 2]];\nif (a) {\n  ok();\n} else {\n  no()\n}\nif (b)\n  concluir()\nelse\n  repetir()')
})

test('TypeScript reconhece tipos, funções de seta e objetos e listas aninhados', () => {
  const text = 'interface Conta<T>{nome:string;itens?:T[]}type Lista={chave:number}; const dobro=(x:number):number=>x*2;const teste=async (a:boolean)=>{return {a,notas:[1,2]}}'
  const { output, tree, kinds } = formatted(text, 'typescript')
  assert.deepEqual(kinds, ['type', 'type', 'function', 'function', 'object', 'array'])
  assert.deepEqual(tree.map(node => node.depth), [0, 0, 0, 0, 1, 2])
  assert.equal(text.slice(tree[2].foldFrom, tree[2].foldTo), 'x*2')
  assert.ok(output.includes('interface Conta<T> {\n  nome: string;\n  itens?: T[]\n}'))
  assert.ok(output.includes('const dobro = (x: number): number => x * 2;'))
  assert.ok(output.includes('const teste = async (a: boolean) => {'))
  assert.ok(output.includes('notas: [1, 2]'))
})

test('TypeScript encaixa o tipo anônimo no método que o declara, dentro do namespace', () => {
  const text = 'namespace Modulo{export function executar(modo:{ligado:boolean}){return modo.ligado;}}'
  const { tree, kinds } = formatted(text, 'typescript')
  assert.deepEqual(kinds, ['namespace', 'function', 'type'])
  assert.deepEqual(tree.map(node => node.parent), [undefined, 0, 1])
  assert.equal(tree[2].label, 'Tipo')
})

test('JSX e TSX preservam todo o conteúdo significativo dos elementos', () => {
  const element = '<div className="x  y"> Olá  {nome} <b> ! </b></div>'
  for (const language of ['jsx', 'tsx']) {
    const argument = language === 'jsx' ? 'nome' : 'nome: string'
    const { output, kinds } = formatted('function ola(' + argument + '){return ' + element + '}', language)
    assert.deepEqual(kinds, ['function'])
    assert.equal(output, 'function ola(' + argument + ') {\n  return ' + element + '\n}')
  }
})

test('Java recua classes, métodos e ramos de código minificado com quatro espaços', () => {
  const { output, kinds } = formatted('class C{int calc(int x){if(x>0){return x*2;}else{return -1;}}}', 'java')
  assert.deepEqual(kinds, ['class', 'method', 'if', 'else'])
  assert.equal(output, [
    'class C {',
    '    int calc(int x) {',
    '        if (x > 0) {',
    '            return x * 2;',
    '        } else {',
    '            return -1;',
    '        }',
    '    }',
    '}',
  ].join('\n'))
})

test('Java distingue construtor vazio, laço, switch e tratamento de exceções', () => {
  const text = 'class Caixa{Caixa(){}void teste(){for(int i=0;i<3;i++){switch(i){case 1:fix();break;default:next();}}try{foo();}catch(Exception ex){throw ex;}finally{}}}'
  const { output, tree, kinds } = formatted(text, 'java')
  assert.deepEqual(kinds, ['class', 'method', 'method', 'for', 'switch', 'try', 'catch', 'finally'])
  assert.equal(tree[1].foldFrom, undefined)
  assert.ok(output.includes('for (int i = 0; i < 3; i++) {'))
  assert.ok(output.includes('case 1:\n                    fix();'))
  assert.ok(output.includes('} catch (Exception ex) {'))
  assert.ok(output.includes('} finally {}'))
})

test('PHP entende readonly e preserva interpolações e espaços fora do código', () => {
  const text = '<?php final readonly class T{public function foo($nome){if($nome){return "Oi, $nome";}else{return null;}}} ?> <span><?= $x  ?></span>'
  const { output, kinds } = formatted(text, 'php')
  assert.deepEqual(kinds, ['class', 'method', 'if', 'else'])
  assert.ok(output.includes('final readonly class T {\n    public function foo($nome) {'))
  assert.ok(output.includes('            return "Oi, $nome";'))
  assert.ok(output.endsWith(' ?> <span><?= $x  ?></span>'))
  assert.equal(formatted('<?php readonly class C{}', 'php').tree[0].label, 'readonly class C')
  assert.equal(formatted('<?php abstract readonly class C{}', 'php').tree[0].label, 'abstract readonly class C')
})

test('PHP preserva heredoc e reconhece condições entre tags, funções e array()', () => {
  const string = '<<<TXT\n  x {literal} $foo\n\t y\nTXT;'
  const text = '<?php $txt=' + string + '\nif($x): ?> <b>Olá!</b><?php else: ?> <span>Não.</span><?php endif; $f=fn($x)=>$x+1; $arr=array("a"=>1);'
  const { output, kinds } = formatted(text, 'php')
  assert.deepEqual(kinds, ['if', 'else', 'function', 'array'])
  assert.ok(output.includes(string))
  assert.ok(output.includes('?> <b>Olá!</b><?php else: ?> <span>Não.</span><?php endif;'))
  assert.ok(output.endsWith('$arr = array("a" => 1);'))
})

test('Python mantém o recuo por tabulações, CRLF, comentários, strings multilinha e f-strings', () => {
  const text = 'class Ligacao:\r\n\tdef teste(self,x=1):\r\n\t\tif x>0:\r\n\t\t\treturn f"{x+1}" # ação\r\n\t\telif x<0:\r\n\t\t\treturn -1\r\n\t\telse:\r\n\t\t\treturn """a\r\n  b"""\r\n'
  const { output, kinds, tree } = formatted(text, 'python')
  assert.deepEqual(kinds, ['class', 'function', 'if', 'elif', 'else'])
  assert.equal(output, text.replace('self,x', 'self, x').replace('x>0', 'x > 0').replace('x<0', 'x < 0'))
  assert.equal(text.slice(tree[2].foldFrom, tree[2].foldTo), '\r\n\t\t\treturn f"{x+1}" # ação')
})

test('C++ e Rust preservam as macros sem perder as estruturas do código ao redor', () => {
  const directive = '#define TEST(x) x \\\n+ 1\n'
  const cpp = formatted(directive + 'class C{int f(){int i=0;return TEST(i);}}; int main(){return 0;}', 'cpp')
  assert.deepEqual(cpp.kinds, ['class', 'function', 'function'])
  assert.ok(cpp.output.startsWith(directive))
  assert.ok(cpp.output.includes('int i = 0;'))
  assert.ok(cpp.output.includes('};\nint main() {'))
  const rust = formatted('fn main(){let a=1;if a>0{println!("ok  {}" , a);}else{panic!();}}', 'rust')
  assert.deepEqual(rust.kinds, ['function', 'if', 'else'])
  assert.ok(rust.output.includes('println!("ok  {}" , a);'))
  assert.equal(formatted('fn add(x:i32)->i32{x+1}', 'rust').output, 'fn add(x: i32) -> i32 {\n    x + 1\n}')
})

test('C++ organiza declarações dentro de namespace e inicialização na condição', () => {
  const { output } = formatted('namespace A{class C{};int calc(){if(int i=foo()){return i;}return 0;}}', 'cpp')
  assert.ok(output.includes('class C {};\n    int calc() {'))
  assert.ok(output.includes('        if (int i = foo()) {\n            return i;\n        }'))
})

test('Fontes vazias são estáveis e sintaxe e linguagens desconhecidas sinalizam o Raw', () => {
  assert.deepEqual(analyzeCode('', 'javascript'), { blocks: [], edits: [] })
  assert.deepEqual(analyzeCode(' \r\n\t', 'python'), { blocks: [], edits: [] })
  assert.throws(() => analyzeCode('function f( {', 'javascript'), /sintaxe.*Raw/)
  assert.throws(() => analyzeCode('<?php ???;', 'php'), /sintaxe.*Raw/)
  assert.throws(() => analyzeCode('<?php readonly function f(){}', 'php'), /sintaxe.*Raw/)
  assert.throws(() => codeParser('desconhecida'), /Raw/)
})

test('Uma árvore de realce incompatível com o resultado não autoriza aplicar a formatação', () => {
  const stale = codeParser('javascript').parse('a=1;')
  assert.throws(() => analyzeCode('a+1;', 'javascript', stale), /sintaxe.*Raw/)
})

test('Análise limita tamanho, profundidade, nós e alterações antes de devolver uma formatação parcial', () => {
  for (const source of [' '.repeat(512 * 1024 + 1), '('.repeat(110) + 'x' + ')'.repeat(110),
    'if(x){}'.repeat(4001), 'a=1;'.repeat(20001)]) {
    assert.throws(() => analyzeCode(source, 'javascript'), /limite.*Raw/)
  }
})
