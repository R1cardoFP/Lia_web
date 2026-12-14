const express = require('express');
const {
  catalogo,
  detalheItem,
  datasEsgotadas,
} = require('../controllers/catalog.controller');
const router = express.Router();
router.get('/catalogo', catalogo);
router.get('/item/:id/datas-esgotadas', datasEsgotadas);
router.get('/item/:id', detalheItem);
module.exports = router;
