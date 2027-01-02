// Regra única dos centros que uma pessoa pode usar, sem exceção para gestores.
// O centro 1 é o "Sem Centro de Custo" e está aberto a todos. Leva um parâmetro: o id do utilizador
const AUTHORIZED_COST_CENTER = `cc.active = 1
          AND (
            cc.id = 1
            OR EXISTS (
              SELECT 1
                FROM cost_center_user ccu
               WHERE ccu.cost_center_id = cc.id
                 AND ccu.user_id = ?
            )
          )`;

async function listAuthorizedCostCenters(db, userId) {
  const [costCenters] = await db.query(
    `SELECT cc.id, cc.name
         FROM cost_centers cc
        WHERE ${AUTHORIZED_COST_CENTER}
        ORDER BY cc.id ASC`,
    [userId],
  );
  return costCenters;
}

async function canUseCostCenter(db, costCenterId, userId) {
  const [costCenters] = await db.query(
    `SELECT cc.id
         FROM cost_centers cc
        WHERE cc.id = ?
          AND ${AUTHORIZED_COST_CENTER}
        LIMIT 1`,
    [costCenterId, userId],
  );
  return costCenters.length > 0;
}

module.exports = { listAuthorizedCostCenters, canUseCostCenter };
