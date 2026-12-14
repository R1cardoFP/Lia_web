const express = require('express');
const { requireSanctumToken } = require('../middleware/sanctum.middleware');
const {
  obterPosto,
  listarPostos,
  listarReservasEspaco,
  verificarDisponibilidade,
  criarReservaEspaco,
  atualizarReservaEspaco,
  pesquisarEquipamentos,
  criarPosto,
  atualizarPosto,
  desativarPosto,
} = require('../controllers/lia-space.controller');

const router = express.Router();

router.get('/lia-space/postos', requireSanctumToken, listarPostos);
router.get('/lia-space/reservas', requireSanctumToken, listarReservasEspaco);
router.get('/lia-space/pesquisa-equipamentos', requireSanctumToken, pesquisarEquipamentos);
router.get('/lia-space/detalhe/:spaceCode', requireSanctumToken, obterPosto);
router.post('/lia-space/disponibilidade', requireSanctumToken, verificarDisponibilidade);
router.post('/lia-space/reservar/:spaceId', requireSanctumToken, criarReservaEspaco);
router.put('/lia-space/reserva/:spaceCode', requireSanctumToken, atualizarReservaEspaco);
router.post('/lia-space/posto/:spaceCode', requireSanctumToken, criarPosto);
router.put('/lia-space/posto/:spaceCode', requireSanctumToken, atualizarPosto);
router.delete('/lia-space/posto/:spaceCode', requireSanctumToken, desativarPosto);

module.exports = router;
