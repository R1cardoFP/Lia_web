require('dotenv/config');
const express = require('express');
const cors = require('cors');
const authRoutes = require('./routes/auth.routes');
const adminDashboardRoutes = require('./routes/admin-dashboard.routes');
const adminDataRoutes = require('./routes/admin-data.routes');
const adminInventoryRoutes = require('./routes/admin-inventory.routes');
const adminReservationRoutes = require('./routes/admin-reservation.routes');
const adminReportsRoutes = require('./routes/admin-reports.routes');
const availabilityRoutes = require('./routes/availability.routes');
const catalogRoutes = require('./routes/catalog.routes');
const costCenterRoutes = require('./routes/cost-center.routes');
const profileRoutes = require('./routes/profile.routes');
const reserveRoutes = require('./routes/reserve.routes');
const liaSpaceRoutes = require('./routes/lia-space.routes');
const { startReservationSchedule } = require('./services/reservation-schedule.service');

const app = express();
const defaultHost = process.env.NODE_ENV === 'development' ? '0.0.0.0' : '127.0.0.1';
const host = process.env.HOST ?? defaultHost;
const port = Number(process.env.PORT ?? 3001);

app.use(cors());
app.use(express.json());
app.get('/health', (_request, response) => response.json({ status: 'ok' }));
app.use('/api', authRoutes);
app.use('/api', adminDashboardRoutes);
app.use('/api', adminDataRoutes.router);
app.use('/api', adminInventoryRoutes);
app.use('/api', adminReservationRoutes);
app.use('/api', adminReportsRoutes);
app.use('/api', availabilityRoutes);
app.use('/api', catalogRoutes);
app.use('/api', costCenterRoutes);
app.use('/api', profileRoutes);
app.use('/api', reserveRoutes);
app.use('/api', liaSpaceRoutes);

app.listen(port, host, () => {
  console.log(`Server listening at http://${host}:${port}`);
  startReservationSchedule();
}).on('error', (error) => {
  console.error(error);
  process.exit(1);
});
