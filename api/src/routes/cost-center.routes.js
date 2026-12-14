const express = require('express');
const { listarCentrosCusto, listarCiclicas } = require('../controllers/cost-center.controller');
const { requireSanctumToken } = require('../middleware/sanctum.middleware');

const router = express.Router();

router.get('/centros-custo', requireSanctumToken, listarCentrosCusto);
router.get('/ciclicas', requireSanctumToken, listarCiclicas);

module.exports = router;

