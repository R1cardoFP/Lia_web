const express = require('express');
const controller = require('../controllers/admin-reservation.controller');
const { requireSanctumToken } = require('../middleware/sanctum.middleware');
const { requireUserTypes } = require('../middleware/require-user-types.middleware');

const router = express.Router();

router.use('/admin/reservas', requireSanctumToken, requireUserTypes(1, 2));
router.get('/admin/reservas', controller.list);
router.get('/admin/reservas/:id', controller.details);
router.post('/admin/reservas/:id/autorizar', controller.authorize);
router.post('/admin/reservas/:id/recusar', controller.decline);
router.post('/admin/reservas/:id/entregar', controller.deliver);
router.post('/admin/reservas/:id/receber', controller.receive);
router.post('/admin/reservas/:id/finalizar', controller.finalize);
router.post('/admin/reservas/:id/pagar', controller.pay);
router.post('/admin/reservas/:id/cancelar', controller.cancel);

module.exports = router;
