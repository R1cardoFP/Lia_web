const express = require('express');
const { dashboard } = require('../controllers/admin-dashboard.controller');
const { requireSanctumToken } = require('../middleware/sanctum.middleware');

const router = express.Router();

router.get('/admin/dashboard', requireSanctumToken, dashboard);

module.exports = router;
