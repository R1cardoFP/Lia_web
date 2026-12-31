const pool = require('../config/database.config');
const { listAuthorizedCostCenters } = require('../services/cost-center.service');

async function listarCentrosCusto(request, response) {
  try {
    const centros = await listAuthorizedCostCenters(pool, request.user.id);

    return response.status(200).json({
      status: 'success',
      data: centros,
    });
  } catch (error) {
    console.error(error);
    return response.status(500).json({
      status: 'error',
      message: 'Erro ao carregar centros de custo.',
    });
  }
}

async function listarCiclicas(_request, response) {
  try {
    const [ciclicas] = await pool.query(
      'SELECT id, dia_semana FROM ciclica ORDER BY id ASC',
    );

    return response.status(200).json({
      status: 'success',
      data: ciclicas,
    });
  } catch (error) {
    console.error(error);
    return response.status(500).json({
      status: 'error',
      message: 'Erro ao carregar opções cíclicas.',
    });
  }
}

module.exports = { listarCentrosCusto, listarCiclicas };
