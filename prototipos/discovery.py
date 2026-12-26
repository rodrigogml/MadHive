"""Primeiro consumidor do BigHeads no MadHive. Uma entrevista local, um turno por vez."""

from __future__ import annotations

from collections.abc import Mapping
from pathlib import Path
from threading import Lock

from bigheads import BigHeadsExecutor, ExecutionBackend, ExecutionRequest, ExecutorConfig, SessionNotFoundError

DISCOVERY = "tlf-sdd-1-discovery-briefing"
WORK = "discovery-briefing"
BLOCKS = ("text", "question")


def criar_executor(catalogo: Path, *, backend: ExecutionBackend) -> BigHeadsExecutor:
    """O transporte é escolhido pelo chamador local, nunca por uma mensagem do chat."""
    if backend is None:
        raise ValueError("Escolha explicitamente o transporte do piloto.")
    return BigHeadsExecutor(ExecutorConfig(
        catalog_paths=(catalogo,),
        supported_block_types=BLOCKS,
        structured_output=True,
        sandbox="read-only",
    ), backend=backend)


def _texto(valor):
    if not isinstance(valor, str) or not valor.strip():
        raise ValueError("Texto obrigatório na mensagem do Discovery.")
    return valor


def apresentar(mensagem):
    """Converte a pergunta validada para os blocos internos, sem devolver a continuação."""
    if isinstance(mensagem, str):
        return [{"id": "b1", "version": 1, "type": "text", "text": _texto(mensagem)}]
    if (not isinstance(mensagem, Mapping) or type(mensagem.get("version")) is not int
            or mensagem["version"] != 1 or not isinstance(mensagem.get("blocks"), (list, tuple))
            or not mensagem["blocks"]):
        raise ValueError("Formato de mensagem incompatível com o piloto.")

    blocos = []
    tem_pergunta = False
    for indice, origem in enumerate(mensagem["blocks"], 1):
        base = {"id": f"b{indice}", "version": 1}
        if not isinstance(origem, Mapping):
            raise ValueError("Bloco incompatível com o piloto.")
        if origem.get("type") == "text":
            blocos.append({**base, "type": "text", "text": _texto(origem.get("text"))})
            continue
        if origem.get("type") != "question" or tem_pergunta:
            raise ValueError("O Discovery admite texto e uma pergunta por pausa.")
        tem_pergunta = True
        if (not isinstance(origem.get("options"), (list, tuple))
                or not all(isinstance(o, Mapping) for o in origem["options"])
                or not all(isinstance(origem.get(k), bool) for k in ("multiple", "free_text"))):
            raise ValueError("Estrutura de pergunta incompatível com o piloto.")
        opcoes = [{"value": _texto(o.get("id")), "label": _texto(o.get("label"))} for o in origem["options"]]
        if len({o["value"] for o in opcoes}) != len(opcoes):
            raise ValueError("Identificadores de opção repetidos.")
        if len({o["label"] for o in opcoes}) != len(opcoes):
            raise ValueError("A resposta textual exige rótulos distintos.")
        pergunta = _texto(origem.get("question"))
        if not opcoes and origem["free_text"]:
            blocos.append({**base, "type": "text", "text": pergunta})
            continue
        if len(opcoes) < 2:
            raise ValueError("A escolha do piloto exige pelo menos duas alternativas.")
        blocos.append({
            **base, "type": "choice", "groupId": "discovery", "name": "escolha",
            "prompt": pergunta, "multiple": origem["multiple"],
            "freeText": origem["free_text"], "options": opcoes,
        })
    return blocos


def resposta_do_criador(mensagem, escolhas, comentario):
    """Recupera os rótulos da própria pausa e preserva o comentário sem inferir decisões."""
    blocos = apresentar(mensagem)
    escolha = next((b for b in blocos if b["type"] == "choice"), None)
    if not isinstance(comentario, str) or not isinstance(escolhas, (list, tuple)):
        raise ValueError("A resposta exige texto e uma lista de identificadores.")
    if not all(isinstance(i, str) for i in escolhas) or len(set(escolhas)) != len(escolhas):
        raise ValueError("Seleção inválida.")
    if not escolha and escolhas:
        raise ValueError("A pergunta aceita somente texto.")
    partes = []
    if escolha:
        if comentario.strip() and not escolha["freeText"]:
            raise ValueError("A pergunta não aceita comentário.")
        opcoes = {o["value"]: o["label"] for o in escolha["options"]}
        if (len(escolhas) > 1 and not escolha["multiple"]) or not set(escolhas) <= opcoes.keys():
            raise ValueError("Escolha incompatível com a pergunta original.")
        if escolhas:
            partes.append(", ".join(opcoes[i] for i in escolhas))
    if comentario.strip():
        partes.append(comentario)
    if not partes:
        raise ValueError("Responda à pergunta antes de enviar.")
    return "\n\n".join(partes)


class Entrevista:
    """A instância pertence a uma conversa. A pausa e a sessão ficam no processo local."""

    def __init__(self, executor, projeto: Path):
        self.executor = executor
        self.projeto = projeto.resolve()
        self._pausa = None
        self._lock = Lock()

    def iniciar(self, pedido: str, *, tipos=BLOCKS):
        with self._lock:
            if self._pausa is not None:
                raise ValueError("A entrevista já tem uma pausa pendente.")
            chamada = self.executor.prepare(ExecutionRequest(
                specialist_id=DISCOVERY, work_id=WORK, working_directory=self.projeto,
                inputs={"project_root": ".", "request": _texto(pedido)},
                allowed_block_types=tipos,
            ))
            return self._executar(chamada)

    def retomar(self, chamada_id, *, escolhas=(), comentario="", tipos=None, reconstruir=False):
        """Sem nova seleção, o executor mantém os tipos permitidos na chamada anterior."""
        with self._lock:
            pausa = self._pausa
            if pausa is None or chamada_id != pausa.call_id:
                raise ValueError("A pausa não pertence a esta conversa ou já foi consumida.")
            if pausa.status == "needs_creator":
                resposta = resposta_do_criador(pausa.message_to_creator, escolhas, comentario)
            elif escolhas or comentario:
                raise ValueError("Uma continuação técnica não recebe resposta do criador.")
            else:
                resposta = None
            chamada = self.executor.prepare_resume(
                pausa, creator_response=resposta, allowed_block_types=tipos, reconstruct=reconstruir,
            )
            return self._executar(chamada)

    def _executar(self, chamada):
        # Uma saída inválida ainda pode ter sido gerada após o recebimento da resposta.
        anterior = self._pausa
        self._pausa = None
        try:
            resultado = self.executor.execute(chamada)
        except SessionNotFoundError:
            self._pausa = anterior
            raise
        turno = {"callId": resultado.call_id, "status": resultado.status}
        if resultado.status == "needs_creator":
            turno["blocks"] = apresentar(resultado.message_to_creator)
        elif resultado.status == "failed":
            turno["reason"] = resultado.reason
        elif resultado.status == "completed":
            turno["outcome"] = resultado.outcome
        self._pausa = resultado.continuation
        return turno
