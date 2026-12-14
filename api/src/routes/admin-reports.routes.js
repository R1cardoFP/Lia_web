const express = require('express');
const {
  units,
  reservations,
  liaReservations,
} = require('../controllers/admin-reports.controller');
const { requireSanctumToken } = require('../middleware/sanctum.middleware');

const router = express.Router();

router.get('/admin/reports/units', requireSanctumToken, units);
router.get('/admin/reports/reservations', requireSanctumToken, reservations);
router.get('/admin/reports/lia-reservations', requireSanctumToken, liaReservations);

module.exports = router;
