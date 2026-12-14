const express = require('express');
const {
  catalogo,
  detalheItem,
  datasEsgotadas,
  listarCategorias,
} = require('../controllers/catalog.controller');
const router = express.Router();
router.get('/categorias', listarCategorias);
router.get('/catalogo', catalogo);
router.get('/item/:id/datas-esgotadas', datasEsgotadas);
router.get('/item/:id', detalheItem);
module.exports = router;

