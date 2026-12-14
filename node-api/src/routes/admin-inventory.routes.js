const express = require('express');
const {
  itemUnitList,
  itemUnitDetail,
  updateItemUnit,
  annulItemUnit,
  createItem,
  itemDetail,
  updateItem,
  kitUnitList,
  kitUnitDetail,
  updateKitUnit,
  annulKitUnit,
  createKit,
  kitDetail,
  updateKit,
} = require('../controllers/admin-inventory.controller');
const { requireSanctumToken } = require('../middleware/sanctum.middleware');
const { requireUserTypes } = require('../middleware/require-user-types.middleware');

const router = express.Router();
const adminTypes = requireUserTypes(1, 2);

router.get('/admin/inventory/item-unities', requireSanctumToken, adminTypes, itemUnitList);
router.get('/admin/inventory/item-unities/:id', requireSanctumToken, adminTypes, itemUnitDetail);
router.put('/admin/inventory/item-unities/:id', requireSanctumToken, adminTypes, updateItemUnit);
router.post('/admin/inventory/item-unities/:id/annul', requireSanctumToken, adminTypes, annulItemUnit);
router.post('/admin/inventory/items', requireSanctumToken, adminTypes, createItem);
router.get('/admin/inventory/items/:id', requireSanctumToken, adminTypes, itemDetail);
router.put('/admin/inventory/items/:id', requireSanctumToken, adminTypes, updateItem);

router.get('/admin/inventory/kit-unities', requireSanctumToken, adminTypes, kitUnitList);
router.get('/admin/inventory/kit-unities/:id', requireSanctumToken, adminTypes, kitUnitDetail);
router.put('/admin/inventory/kit-unities/:id', requireSanctumToken, adminTypes, updateKitUnit);
router.post('/admin/inventory/kit-unities/:id/annul', requireSanctumToken, adminTypes, annulKitUnit);
router.post('/admin/inventory/kits', requireSanctumToken, adminTypes, createKit);
router.get('/admin/inventory/kits/:id', requireSanctumToken, adminTypes, kitDetail);
router.put('/admin/inventory/kits/:id', requireSanctumToken, adminTypes, updateKit);

module.exports = router;
