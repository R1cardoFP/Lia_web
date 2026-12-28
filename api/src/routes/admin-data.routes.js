const express = require('express');
const controller = require('../controllers/admin-data.controller');
const { requireSanctumToken } = require('../middleware/sanctum.middleware');
const { requireUserTypes } = require('../middleware/require-user-types.middleware');

const router = express.Router();

const adminOnly = [requireSanctumToken, requireUserTypes(1)];
const userManagement = [requireSanctumToken, requireUserTypes(1, 2)];
const centerCreate = [requireSanctumToken, requireUserTypes(1, 3)];

router.get('/admin/categories', ...adminOnly, controller.listarCategorias);
router.get('/admin/categories/:id', ...adminOnly, controller.obterCategoria);
router.post('/admin/categories', ...adminOnly, controller.criarCategoria);
router.put('/admin/categories/:id', ...adminOnly, controller.atualizarCategoria);
router.delete('/admin/categories/:id', ...adminOnly, controller.eliminarCategoria);

router.get('/admin/cost-centers', ...adminOnly, controller.listarCentrosCusto);
router.get('/admin/cost-centers/users', ...centerCreate, controller.listarUtilizadoresCentro);
router.post('/admin/cost-centers', ...centerCreate, controller.criarCentroCusto);
router.put('/admin/cost-centers/:id', ...adminOnly, controller.atualizarCentroCusto);
router.get('/admin/cost-centers/:id/reservations', ...adminOnly, controller.obterReservasCentroCusto);
router.get('/admin/cost-centers/:id/summary', ...adminOnly, controller.obterResumoCentroCusto);
router.put('/admin/cost-centers/:id/pay', ...adminOnly, controller.pagarCentroCusto);
router.put('/admin/cost-centers/:id/activate', ...adminOnly, controller.reativarCentroCusto);
router.delete('/admin/cost-centers/:id', ...adminOnly, controller.eliminarCentroCusto);

router.get('/admin/users', ...userManagement, controller.listarUtilizadores);
router.get('/admin/users/:id', ...userManagement, controller.obterUtilizador);
router.put('/admin/users/:id', ...userManagement, controller.atualizarTipoUtilizador);

router.get('/admin/availability', ...adminOnly, controller.listarDisponibilidadeAdmin);
router.get('/admin/availability/:id', ...adminOnly, controller.obterDisponibilidade);
router.post('/admin/availability', ...adminOnly, controller.criarDisponibilidade);
router.put('/admin/availability/:id', ...adminOnly, controller.atualizarDisponibilidade);
router.delete('/admin/availability', ...adminOnly, controller.eliminarTodaDisponibilidade);
router.delete('/admin/availability/:id', ...adminOnly, controller.eliminarDisponibilidade);

module.exports = { router };
