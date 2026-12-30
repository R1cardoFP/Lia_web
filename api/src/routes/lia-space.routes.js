const express = require('express');
const { requireSanctumToken } = require('../middleware/sanctum.middleware');
const { requireUserTypes } = require('../middleware/require-user-types.middleware');
const {
  obterPosto,
  listarPostos,
  listarReservasEspaco,
  meuPosto,
  verificarDisponibilidade,
  criarReservaEspaco,
  atualizarReservaEspaco,
  pesquisarEquipamentos,
  criarPosto,
  atualizarPosto,
  desativarPosto,
} = require('../controllers/lia-space.controller');

const router = express.Router();

// Qualquer utilizador com sessão: um posto pode ser reservado para quem não é bolseiro.
// O controlador só devolve as atribuições da própria pessoa
router.get('/lia-space/meu-posto', requireSanctumToken, meuPosto);
router.get('/lia-space/postos', requireSanctumToken, requireUserTypes(1, 2, 3), listarPostos);
router.get('/lia-space/reservas', requireSanctumToken, requireUserTypes(1, 2, 3), listarReservasEspaco);
router.get('/lia-space/pesquisa-equipamentos', requireSanctumToken, requireUserTypes(1, 2), pesquisarEquipamentos);
router.get('/lia-space/detalhe/:spaceCode', requireSanctumToken, requireUserTypes(1, 2, 3), obterPosto);
router.post('/lia-space/disponibilidade', requireSanctumToken, requireUserTypes(1, 2, 3), verificarDisponibilidade);
router.post('/lia-space/reservar/:spaceId', requireSanctumToken, requireUserTypes(1, 2, 3), criarReservaEspaco);
router.put('/lia-space/reserva/:spaceCode', requireSanctumToken, requireUserTypes(1, 2), atualizarReservaEspaco);
router.post('/lia-space/posto/:spaceCode', requireSanctumToken, requireUserTypes(1, 2), criarPosto);
router.put('/lia-space/posto/:spaceCode', requireSanctumToken, requireUserTypes(1, 2), atualizarPosto);
router.delete('/lia-space/posto/:spaceCode', requireSanctumToken, requireUserTypes(1, 2), desativarPosto);

module.exports = router;
