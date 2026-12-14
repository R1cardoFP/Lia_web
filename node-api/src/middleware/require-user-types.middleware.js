function requireUserTypes(...allowedTypes) {
  return function userTypeGuard(request, response, next) {
    if (!allowedTypes.includes(Number(request.user?.user_type_id))) {
      return response.status(403).json({
        status: 'error',
        message: 'Não tens permissão para realizar esta operação.',
      });
    }

    return next();
  };
}

module.exports = { requireUserTypes };
