const pool = require('../config/database.config');

function dataTexto(valor) {
  if (valor instanceof Date) {
    const ano = valor.getFullYear();
    const mes = String(valor.getMonth() + 1).padStart(2, '0');
    const dia = String(valor.getDate()).padStart(2, '0');
    return `${ano}-${mes}-${dia}`;
  }
  return String(valor).slice(0, 10);
}

async function listarDisponibilidade(request, response) {
  try {
    const temFiltroMes = request.query?.month != null || request.query?.year != null;
    let horarios;

    if (temFiltroMes) {
      const mes = Number(request.query?.month);
      const ano = Number(request.query?.year);
      if (!Number.isInteger(mes) || mes < 1 || mes > 12 || !Number.isInteger(ano) || ano < 1970 || ano > 2100) {
        return response.status(422).json({
          status: 'error',
          message: 'Mês ou ano inválido.',
        });
      }
      [horarios] = await pool.query(
        `SELECT data, descricao
         FROM disponibilidade
         WHERE MONTH(data) = ? AND YEAR(data) = ?
         ORDER BY data ASC`,
        [mes, ano],
      );
    } else {
      // Busca apenas horários de hoje em diante e ainda não expirados
      [horarios] = await pool.query(
        `SELECT data, descricao
         FROM disponibilidade
         WHERE DATE(data) >= CURDATE()
           AND (data_expiracao IS NULL OR data_expiracao >= NOW())
         ORDER BY data ASC`,
      );
    }

    const dados = horarios.map((linha) => ({
      data: dataTexto(linha.data),
      descricao: linha.descricao,
    }));

    return response.status(200).json({
      status: 'success',
      data: dados,
    });
  } catch (error) {
    console.error(error);
    return response.status(500).json({
      status: 'error',
      message: `Erro ao carregar disponibilidade: ${error.message}`,
    });
  }
}

module.exports = { listarDisponibilidade };
