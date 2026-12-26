"""Contrato do MadHive com o executor instalado. Só o transporte e o pacote futuro são simulados."""

import json
import os
import unittest
from copy import deepcopy
from pathlib import Path
from tempfile import TemporaryDirectory
from unittest.mock import patch

from bigheads import BackendResult, ConfigurationError, ExecutionRequest, OutputValidationError, SessionNotFoundError
from jsonschema import Draft202012Validator

from prototipos.discovery import DISCOVERY, WORK, Entrevista, apresentar, criar_executor, resposta_do_criador


RAIZ = Path(__file__).resolve().parents[2]
CATALOGO = Path(os.environ.get("BIGHEADS_CATALOG", RAIZ.parent / "bigheads" / "catalog"))
PEDIDO = "Calculadora de descontos para desktop e terminal Linux."
PERGUNTA = "Na primeira abertura da janela, você prefere o espaçamento compacto ou confortável?"
EXEMPLO = json.loads((RAIZ / "docs/conversas/discovery.needs-creator.json").read_text(encoding="utf-8"))
MENSAGEM = EXEMPLO["result"]["message_to_creator"]
AMOSTRAS = json.loads((RAIZ / "prototipos/discovery-exemplos.js").read_text(
    encoding="utf-8").split("const exemplosDiscovery = ", 1)[1])
CHAT = Draft202012Validator(json.loads((RAIZ / "definitions/schemas/chat.schema.json").read_text(
    encoding="utf-8"))).evolve(schema={"$ref": "#/$defs/creatorPresentation"})


def saida(status, **dados):
    return {"result": {"status": status, **dados}, "summary": "Turno de teste."}


PAUSA = saida("needs_creator", message_to_creator=PERGUNTA)
FIM = saida("completed", outcome="briefing_saved", outputs={
    "briefing_path": "docs-tlf/discovery/20261225-briefing.md", "dimensions_covered": 8,
    "open_item_count": 0, "curation_file_created": False,
})


class TransporteLocal:
    def __init__(self):
        self.chamadas = []
        self.saidas = []

    def run(self, call, config, *, on_event, cancel_event):
        self.chamadas.append(call)
        resposta = json.dumps(self.saidas.pop(0), ensure_ascii=False)
        return BackendResult(resposta, session_id=call.session_id or "sessao-local")


def pacote_experimental(executor):
    """Em memória, simula publicação de text, question e um tipo fora do piloto."""
    def objeto(**campos):
        return {"type": "object", "additionalProperties": False, "properties": campos, "required": list(campos)}

    texto = {"type": "string", "minLength": 1}
    tipos = [
        objeto(type={"const": "text"}, text=texto),
        objeto(type={"const": "question"}, question=texto, multiple={"type": "boolean"},
               free_text={"type": "boolean"}, options={"type": "array", "items": objeto(id=texto, label=texto)}),
        objeto(type={"const": "html"}, html=texto),
    ]
    mensagem = objeto(version={"const": 1}, blocks={"type": "array", "minItems": 1, "items": {"anyOf": tipos}})
    pacote = executor.catalog.get_specialist(DISCOVERY)
    variantes = pacote.output_schema["properties"]["result"]["anyOf"]
    pausa = next(v for v in variantes if "message_to_creator" in v["properties"])
    pausa["properties"]["message_to_creator"] = deepcopy(mensagem)
    pacote.get_work(WORK).input_schema["properties"]["message_to_creator"] = deepcopy(mensagem)
    return patch.object(executor.catalog, "get_specialist", return_value=pacote)


class IntegracaoDiscovery(unittest.TestCase):
    def setUp(self):
        temp = TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.projeto = Path(temp.name)
        self.backend = TransporteLocal()
        self.executor = criar_executor(CATALOGO, backend=self.backend)
        self.entrevista = Entrevista(self.executor, self.projeto)

    def conferir_amostra(self, turno, chave):
        self.assertEqual(set(turno), {"callId", "status", "blocks"})
        self.assertEqual(turno["status"], "needs_creator")
        CHAT.validate({"contractVersion": "0.1", "blocks": turno["blocks"]})
        self.assertEqual(turno["blocks"], AMOSTRAS[chave])

    def test_referencia_para_executor_php(self):
        """Confere os casos compartilhados sem decodificar a resposta antes do executor."""
        arquivo = RAIZ / "docs/conversas/executor-php.casos.json"
        contrato = json.loads(arquivo.read_text(encoding="utf-8"))
        chamada = self.executor.prepare(ExecutionRequest(
            specialist_id=contrato["specialist_id"], work_id=contrato["work_id"],
            inputs=contrato["inputs"], working_directory=self.projeto,
        ))
        self.assertEqual(chamada.specialist_version, contrato["specialist_version"])
        for caso in contrato["cases"]:
            with self.subTest(caso=caso["id"]):
                try:
                    documento = chamada.validate(caso["raw_response"])
                    observado = {"status": documento["result"]["status"]}
                except OutputValidationError:
                    observado = {"error": "OutputValidationError"}
                self.assertEqual(observado, caso["expected"])
        self.assertEqual(self.backend.chamadas, [])

    def test_pacote_publicado_retomada_e_continuacao_tecnica(self):
        self.backend.saidas.extend([PAUSA, saida("continue"), FIM])
        inicio = self.entrevista.iniciar(PEDIDO)
        self.conferir_amostra(inicio, "texto")
        primeira = self.backend.chamadas[0]
        self.assertEqual(json.loads(primeira.prompt), {"project_root": ".", "request": PEDIDO})
        self.assertEqual(primeira.allowed_block_types, ())
        self.assertEqual(self.executor.config.sandbox, "read-only")
        with self.assertRaises(OutputValidationError):
            primeira.validate(json.dumps(EXEMPLO))
        tecnica = self.entrevista.retomar(inicio["callId"], comentario="Compacto.")
        self.assertEqual(tecnica["status"], "continue")
        segunda = self.backend.chamadas[1]
        self.assertEqual(segunda.prompt, "Compacto.")
        self.assertEqual(segunda.session_id, "sessao-local")
        self.assertEqual(segunda.execution_id, primeira.execution_id)
        self.assertNotEqual(tecnica["callId"], inicio["callId"])
        with self.assertRaises(ValueError):
            self.entrevista.retomar(tecnica["callId"], comentario="Outra resposta.")
        fim = self.entrevista.retomar(tecnica["callId"])
        self.assertEqual((fim["status"], fim["outcome"]), ("completed", "briefing_saved"))
        self.assertEqual(list(self.projeto.iterdir()), [])
        self.assertEqual(len(self.backend.chamadas), 3)

    def test_pausa_local_uso_unico_e_reconstrucao_textual(self):
        self.backend.saidas.extend([PAUSA, PAUSA, saida("failed", reason="Ensaio encerrado.")])
        outra = Entrevista(self.executor, self.projeto)
        chave = self.entrevista.iniciar(PEDIDO)["callId"]
        outra.iniciar(PEDIDO)
        with self.assertRaises(ValueError):
            outra.retomar(chave, comentario="Compacto.")
        with self.assertRaises(ValueError):
            self.entrevista.iniciar("Recomeçar")
        for invalida in ({"comentario": "  "}, {"escolhas": ["compacto"]}):
            with self.assertRaises(ValueError):
                self.entrevista.retomar(chave, **invalida)
        fim = self.entrevista.retomar(chave, comentario="Confortável.", reconstruir=True)
        self.assertEqual((fim["status"], fim["reason"]), ("failed", "Ensaio encerrado."))
        self.assertEqual(json.loads(self.backend.chamadas[-1].prompt), {
            "project_root": ".", "request": PEDIDO,
            "message_to_creator": PERGUNTA, "creator_response": "Confortável.",
        })
        with self.assertRaises(ValueError):
            self.entrevista.retomar(chave, comentario="Repetida.")
        self.assertEqual(len(self.backend.chamadas), 3)

    def test_blocos_restringir_proxima_saida_preserva_entrada_e_selecao(self):
        somente_texto = {"version": 1, "blocks": [{"type": "text", "text": "E no terminal?"}]}
        self.backend.saidas.extend([EXEMPLO, saida("needs_creator", message_to_creator=somente_texto), FIM])
        with pacote_experimental(self.executor):
            inicio = self.entrevista.iniciar(PEDIDO)
            self.conferir_amostra(inicio, "blocos")
            primeira = self.backend.chamadas[0]
            self.assertEqual(primeira.allowed_block_types, ("text", "question"))
            html = {"version": 1, "blocks": [*MENSAGEM["blocks"], {"type": "html", "html": "<p>Teste</p>"}]}
            with self.assertRaises(OutputValidationError):
                primeira.validate(json.dumps(saida("needs_creator", message_to_creator=html)))
            with self.assertRaises(ConfigurationError):
                self.entrevista.retomar(inicio["callId"], escolhas=["compacto"], tipos=("html",))
            self.assertEqual(len(self.backend.chamadas), 1)
            inicio["blocks"][1]["options"][0]["label"] = "Rótulo alterado na tela"
            proxima = self.entrevista.retomar(inicio["callId"], escolhas=["compacto"],
                comentario="Monitores pequenos.", reconstruir=True, tipos=("text",))
            segunda = self.backend.chamadas[1]
            self.assertIsNone(segunda.session_id)
            self.assertEqual(segunda.allowed_block_types, ("text",))
            entrada = json.loads(segunda.prompt)
            self.assertEqual(entrada["message_to_creator"], MENSAGEM)
            self.assertEqual(entrada["creator_response"], "Compacto\n\nMonitores pequenos.")
            self.assertEqual(segunda.input_schema, primeira.input_schema)
            with self.assertRaises(OutputValidationError):
                segunda.validate(json.dumps(EXEMPLO))
            self.assertEqual(primeira.validate(json.dumps(EXEMPLO)), EXEMPLO)
            with self.assertRaises(ValueError):
                self.entrevista.retomar(inicio["callId"], comentario="Turno antigo")
            self.entrevista.retomar(proxima["callId"], comentario="Manter o terminal.")
            self.assertEqual(self.backend.chamadas[2].allowed_block_types, ("text",))

    def test_recusa_transporte_implicito_e_pedido_vazio(self):
        with self.assertRaises(ValueError):
            criar_executor(CATALOGO, backend=None)
        with self.assertRaises(ValueError):
            self.entrevista.iniciar(" ")
        self.assertEqual(self.backend.chamadas, [])

    def test_sessao_ausente_permite_reconstrucao_explicita(self):
        self.backend.saidas.extend([PAUSA, FIM])
        chave = self.entrevista.iniciar(PEDIDO)["callId"]
        with patch.object(self.backend, "run", side_effect=SessionNotFoundError("Sessão indisponível.")):
            with self.assertRaises(SessionNotFoundError):
                self.entrevista.retomar(chave, comentario="Compacto.")
        fim = self.entrevista.retomar(chave, comentario="Compacto.", reconstruir=True)
        self.assertEqual(fim["status"], "completed")
        self.assertIsNone(self.backend.chamadas[-1].session_id)

    def test_saida_invalida_nao_autoriza_reenviar_resposta_ja_entregue(self):
        self.backend.saidas.extend([PAUSA, EXEMPLO])
        chave = self.entrevista.iniciar(PEDIDO)["callId"]
        with self.assertRaises(OutputValidationError):
            self.entrevista.retomar(chave, comentario="Compacto.")
        with self.assertRaises(ValueError):
            self.entrevista.retomar(chave, comentario="Compacto.")
        self.assertEqual(len(self.backend.chamadas), 2)


class MensagemDiscovery(unittest.TestCase):
    def test_respostas_invalidas(self):
        for ids, texto in [(None, ""), ([], None), ([], ""), (["desconhecido"], ""),
                           (["compacto", "compacto"], ""), ([1], ""), (["compacto", "confortavel"], "")]:
            with self.subTest(ids=ids, texto=texto), self.assertRaises(ValueError):
                resposta_do_criador(MENSAGEM, ids, texto)

    def test_multipla_e_texto_livre(self):
        self.assertEqual(resposta_do_criador(MENSAGEM, [], "Decidir depois."), "Decidir depois.")
        mensagem = deepcopy(MENSAGEM)
        mensagem["blocks"][1].update(multiple=True, free_text=False)
        self.assertEqual(resposta_do_criador(mensagem, ["compacto", "confortavel"], ""), "Compacto, Confortável")
        with self.assertRaises(ValueError):
            resposta_do_criador(mensagem, ["compacto"], "Comentário")
        mensagem["blocks"][1].update(options=[], free_text=True)
        self.assertEqual(apresentar(mensagem)[1]["type"], "text")

    def test_recusa_blocos_incompativeis_ou_ambiguos(self):
        pergunta = MENSAGEM["blocks"][1]
        opcao = pergunta["options"][0]
        invalidos = [
            [], [None], [{"type": "html"}], [pergunta, pergunta], [{"type": "question"}],
            [dict(pergunta, options=[opcao])], [dict(pergunta, options=[opcao, opcao])],
            [dict(pergunta, options=[opcao, dict(opcao, id="outro")])],
        ]
        for blocos in invalidos:
            with self.subTest(blocos=blocos), self.assertRaises(ValueError):
                apresentar({"version": 1, "blocks": blocos})
