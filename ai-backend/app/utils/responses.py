from flask import jsonify


class APIError(Exception):
    def __init__(self, status, code, message, *, retry_after=5):
        super().__init__(message)
        self.status = status
        self.code = code
        self.message = message
        self.retry_after = retry_after


def error_response(status, code, message):
    return jsonify(success=False, error={"code": code, "message": message}), status
