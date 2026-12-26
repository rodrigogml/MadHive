'use strict'

// Amostras públicas conferidas por tests/test_discovery.py com o executor local.
const exemplosDiscovery = {
  "texto": [
    {
      "id": "b1",
      "version": 1,
      "type": "text",
      "text": "Na primeira abertura da janela, você prefere o espaçamento compacto ou confortável?"
    }
  ],
  "blocos": [
    {
      "id": "b1",
      "version": 1,
      "type": "text",
      "text": "O texto da calculadora vai acompanhar o tamanho definido no sistema. Você poderá alternar entre os dois espaçamentos."
    },
    {
      "id": "b2",
      "version": 1,
      "type": "choice",
      "groupId": "discovery",
      "name": "escolha",
      "prompt": "Na primeira abertura da janela, qual espaçamento deve vir selecionado?",
      "multiple": false,
      "freeText": true,
      "options": [
        {
          "value": "compacto",
          "label": "Compacto"
        },
        {
          "value": "confortavel",
          "label": "Confortável"
        }
      ]
    }
  ]
}
