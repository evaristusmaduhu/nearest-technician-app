import 'dart:convert';
import 'package:http/http.dart' as http;
import 'api_http_client.dart';

const serverUrl = String.fromEnvironment('SERVER_URL',
    defaultValue: 'https://nt.vigourtech.net');

class ApiException implements Exception {
  final String message;
  final int statusCode;
  final String? code;

  const ApiException(this.message, this.statusCode, {this.code});

  @override
  String toString() => message;
}

class ApiService {
  static Future<http.Client>? _clientFuture;

  static const Map<String, String> _headers = {
    'Accept': 'application/json',
    'Content-Type': 'application/json'
  };

  Future<http.Client> get _client => _clientFuture ??= createApiHttpClient();

  Future<Map<String, dynamic>> registerDevice(
      Map<String, dynamic> payload) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      return _decode(await client.post(Uri.parse('$serverUrl/api/register'),
          headers: _headers, body: jsonEncode(payload)));
    });
  }

  Future<Map<String, dynamic>> login(Map<String, dynamic> payload) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      return _decode(await client.post(Uri.parse('$serverUrl/api/login'),
          headers: _headers, body: jsonEncode(payload)));
    });
  }

  Future<Map<String, dynamic>> forgotPassword(String email) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      return _decode(await client.post(
          Uri.parse('$serverUrl/api/forgot-password'),
          headers: _headers,
          body: jsonEncode({'email': email})));
    });
  }

  Future<Map<String, dynamic>> sendEmailVerification(String email) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      return _decode(await client.post(
          Uri.parse('$serverUrl/api/email-verification/send'),
          headers: _headers,
          body: jsonEncode({'email': email})));
    });
  }

  Future<Map<String, dynamic>> mobileConfig() async {
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.get(
        Uri.parse('$serverUrl/api/mobile/config'),
        headers: _headers,
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> verifyEmail(
      {required String email, required String code}) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      return _decode(await client.post(
          Uri.parse('$serverUrl/api/email-verification/verify'),
          headers: _headers,
          body: jsonEncode({'email': email, 'code': code})));
    });
  }

  Future<Map<String, dynamic>> phoneVerificationProvider() async {
    return _withNetworkErrors(() async {
      final client = await _client;
      return _decode(await client.get(
        Uri.parse('$serverUrl/api/phone-verification/provider'),
        headers: _headers,
      ));
    });
  }

  Future<Map<String, dynamic>> sendPhoneVerification(String phone) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      return _decode(await client.post(
        Uri.parse('$serverUrl/api/phone-verification/send'),
        headers: _headers,
        body: jsonEncode({'phone': phone}),
      ));
    });
  }

  Future<Map<String, dynamic>> verifyPhone({
    required String phone,
    required String verificationId,
    required String code,
  }) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      return _decode(await client.post(
        Uri.parse('$serverUrl/api/phone-verification/verify'),
        headers: _headers,
        body: jsonEncode({
          'phone': phone,
          'verificationId': verificationId,
          'code': code,
        }),
      ));
    });
  }

  Future<List<dynamic>> searchTechnicians({
    required String skill,
    required double lat,
    required double lon,
    required double maxDistanceKm,
    required bool available,
    required double minRating,
  }) async {
    final uri = Uri.parse('$serverUrl/api/technicians/search')
        .replace(queryParameters: {
      'skill': skill,
      'lat': '$lat',
      'lon': '$lon',
      'maxDistanceKm': '$maxDistanceKm',
      'available': '$available',
      'minRating': '$minRating',
    });
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decodeAny(await client.get(uri));
      return body is List ? body : [];
    });
  }

  Future<Map<String, dynamic>> getMarketplaceCategories() async {
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.get(
        Uri.parse('$serverUrl/api/categories'),
        headers: _headers,
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> getMarketplaceServices({
    String? query,
    String? categoryId,
  }) async {
    final params = <String, String>{};
    if (query != null && query.trim().isNotEmpty) params['q'] = query.trim();
    if (categoryId != null && categoryId.isNotEmpty) {
      params['categoryId'] = categoryId;
    }
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.get(
        Uri.parse('$serverUrl/api/services').replace(queryParameters: params),
        headers: _headers,
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> nearbyFundis({
    required String serviceId,
    required double lat,
    required double lon,
    String? customerId,
    String urgency = 'NORMAL',
    double? radiusKm,
  }) async {
    final params = <String, String>{
      'serviceId': serviceId,
      'lat': '$lat',
      'lon': '$lon',
      'urgency': urgency,
      if (customerId != null && customerId.isNotEmpty) 'customerId': customerId,
      if (radiusKm != null) 'radiusKm': '$radiusKm',
    };
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.get(
        Uri.parse('$serverUrl/api/fundis/nearby')
            .replace(queryParameters: params),
        headers: _headers,
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> marketplaceRequests({
    String? customerId,
    String? fundiId,
    String? status,
    bool activeOnly = false,
  }) async {
    final params = <String, String>{
      if (customerId != null && customerId.isNotEmpty) 'customerId': customerId,
      if (fundiId != null && fundiId.isNotEmpty) 'fundiId': fundiId,
      if (status != null && status.isNotEmpty) 'status': status,
      if (activeOnly) 'activeOnly': 'true',
    };
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.get(
        Uri.parse('$serverUrl/api/service-requests')
            .replace(queryParameters: params),
        headers: _headers,
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> fundiLeads(String fundiId) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.get(
        Uri.parse('$serverUrl/api/fundis/$fundiId/leads'),
        headers: _headers,
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> createMarketplaceRequest(
      Map<String, dynamic> payload) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.post(
        Uri.parse('$serverUrl/api/service-requests'),
        headers: _headers,
        body: jsonEncode(payload),
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> uploadRequestAttachments({
    required String requestId,
    required String uploadedByRole,
    String? userId,
    String? fundiId,
    required List<String> filePaths,
  }) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      final request = http.MultipartRequest(
        'POST',
        Uri.parse('$serverUrl/api/service-requests/$requestId/attachments'),
      );
      request.headers['Accept'] = 'application/json';
      request.fields['uploadedByRole'] = uploadedByRole;
      if (userId != null && userId.isNotEmpty) {
        request.fields['userId'] = userId;
      }
      if (fundiId != null && fundiId.isNotEmpty) {
        request.fields['fundiId'] = fundiId;
      }
      for (final path in filePaths) {
        request.files.add(await http.MultipartFile.fromPath(
          'attachments[]',
          path,
        ));
      }

      final streamed = await client.send(request);
      final body = await _decode(await http.Response.fromStream(streamed));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> getMarketplaceRequest(String requestId) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.get(
        Uri.parse('$serverUrl/api/service-requests/$requestId'),
        headers: _headers,
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> marketplaceConversations({
    String? userId,
    String? fundiId,
  }) async {
    final params = <String, String>{
      if (userId != null && userId.isNotEmpty) 'userId': userId,
      if (fundiId != null && fundiId.isNotEmpty) 'fundiId': fundiId,
    };
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.get(
        Uri.parse('$serverUrl/api/conversations')
            .replace(queryParameters: params),
        headers: _headers,
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> marketplaceMessages(
    String conversationId, {
    String? userId,
    String? fundiId,
  }) async {
    final params = <String, String>{
      if (userId != null && userId.isNotEmpty) 'userId': userId,
      if (fundiId != null && fundiId.isNotEmpty) 'fundiId': fundiId,
    };
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.get(
        Uri.parse('$serverUrl/api/conversations/$conversationId/messages')
            .replace(queryParameters: params),
        headers: _headers,
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> sendMarketplaceMessage(
    String conversationId,
    Map<String, dynamic> payload,
  ) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.post(
        Uri.parse('$serverUrl/api/conversations/$conversationId/messages'),
        headers: _headers,
        body: jsonEncode(payload),
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> submitQuote(
      String requestId, Map<String, dynamic> payload) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.post(
        Uri.parse('$serverUrl/api/service-requests/$requestId/quotes'),
        headers: _headers,
        body: jsonEncode(payload),
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> acceptQuote(
      String quoteId, Map<String, dynamic> payload) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.post(
        Uri.parse('$serverUrl/api/quotes/$quoteId/accept'),
        headers: _headers,
        body: jsonEncode(payload),
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> updateJobStatus(
      String requestId, Map<String, dynamic> payload) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.patch(
        Uri.parse('$serverUrl/api/jobs/$requestId/status'),
        headers: _headers,
        body: jsonEncode(payload),
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> favoriteFundis(String customerId) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.get(
        Uri.parse('$serverUrl/api/favorites')
            .replace(queryParameters: {'customerId': customerId}),
        headers: _headers,
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> saveFavoriteFundi({
    required String customerId,
    required String fundiId,
  }) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.post(
        Uri.parse('$serverUrl/api/favorites'),
        headers: _headers,
        body: jsonEncode({
          'customerId': customerId,
          'fundiId': fundiId,
        }),
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> removeFavoriteFundi({
    required String customerId,
    required String fundiId,
  }) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.delete(
        Uri.parse('$serverUrl/api/favorites/$fundiId')
            .replace(queryParameters: {'customerId': customerId}),
        headers: _headers,
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> createReview(
      Map<String, dynamic> payload) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.post(
        Uri.parse('$serverUrl/api/reviews'),
        headers: _headers,
        body: jsonEncode(payload),
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> createDispute(
      Map<String, dynamic> payload) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.post(
        Uri.parse('$serverUrl/api/disputes'),
        headers: _headers,
        body: jsonEncode(payload),
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> initiatePayment(
      Map<String, dynamic> payload) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.post(
        Uri.parse('$serverUrl/api/payments'),
        headers: _headers,
        body: jsonEncode(payload),
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> paymentStatus({
    required String paymentId,
    String? userId,
    String? fundiId,
  }) async {
    final params = <String, String>{
      if (userId != null && userId.isNotEmpty) 'userId': userId,
      if (fundiId != null && fundiId.isNotEmpty) 'fundiId': fundiId,
    };
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.get(
        Uri.parse('$serverUrl/api/payments/$paymentId')
            .replace(queryParameters: params),
        headers: _headers,
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> paymentHistory({
    String? userId,
    String? fundiId,
    String? purpose,
    String? status,
    String? payableType,
    String? payableId,
  }) async {
    final params = <String, String>{
      if (userId != null && userId.isNotEmpty) 'userId': userId,
      if (fundiId != null && fundiId.isNotEmpty) 'fundiId': fundiId,
      if (purpose != null && purpose.isNotEmpty) 'purpose': purpose,
      if (status != null && status.isNotEmpty) 'status': status,
      if (payableType != null && payableType.isNotEmpty)
        'payableType': payableType,
      if (payableId != null && payableId.isNotEmpty) 'payableId': payableId,
    };
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.get(
        Uri.parse('$serverUrl/api/payments').replace(queryParameters: params),
        headers: _headers,
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> marketplaceNotifications(String userId) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decode(await client.get(
        Uri.parse('$serverUrl/api/notifications')
            .replace(queryParameters: {'userId': userId}),
        headers: _headers,
      ));
      return _unwrapData(body);
    });
  }

  Future<Map<String, dynamic>> requestTechnician(
      Map<String, dynamic> payload) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      return _decode(await client.post(Uri.parse('$serverUrl/api/requests'),
          headers: _headers, body: jsonEncode(payload)));
    });
  }

  Future<Map<String, dynamic>> respondToRequest(
      String requestId, Map<String, dynamic> payload) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      return _decode(await client.patch(
          Uri.parse('$serverUrl/api/requests/$requestId/respond'),
          headers: _headers,
          body: jsonEncode(payload)));
    });
  }

  Future<Map<String, dynamic>> completeRequest(
      String requestId, Map<String, dynamic> payload) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      return _decode(await client.patch(
          Uri.parse('$serverUrl/api/requests/$requestId/complete'),
          headers: _headers,
          body: jsonEncode(payload)));
    });
  }

  Future<Map<String, dynamic>> reportRequest(
      String requestId, Map<String, dynamic> payload) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      return _decode(await client.post(
          Uri.parse('$serverUrl/api/requests/$requestId/reports'),
          headers: _headers,
          body: jsonEncode(payload)));
    });
  }

  Future<List<dynamic>> getHistory(
      {String? clientId, String? technicianId, String? status}) async {
    final params = <String, String>{};
    if (clientId != null && clientId.isNotEmpty) {
      params['clientId'] = clientId;
    }
    if (technicianId != null && technicianId.isNotEmpty) {
      params['technicianId'] = technicianId;
    }
    if (status != null && status.isNotEmpty) params['status'] = status;
    return _withNetworkErrors(() async {
      final client = await _client;
      final body = await _decodeAny(await client.get(
          Uri.parse('$serverUrl/api/requests/history')
              .replace(queryParameters: params)));
      return body is List ? body : [];
    });
  }

  Future<Map<String, dynamic>> updateTechnicianLocation(
      String technicianId, double lat, double lon, bool available,
      {String? deviceToken}) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      return _decode(await client.patch(
        Uri.parse('$serverUrl/api/technicians/$technicianId/location'),
        headers: _headers,
        body: jsonEncode({
          'lat': lat,
          'lon': lon,
          'available': available,
          if (deviceToken != null && deviceToken.isNotEmpty)
            'deviceToken': deviceToken,
        }),
      ));
    });
  }

  Future<Map<String, dynamic>> updateUserLocation(
      String userId, double lat, double lon,
      {String? deviceToken}) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      return _decode(await client.patch(
        Uri.parse('$serverUrl/api/users/$userId/location'),
        headers: _headers,
        body: jsonEncode({
          'lat': lat,
          'lon': lon,
          if (deviceToken != null && deviceToken.isNotEmpty)
            'deviceToken': deviceToken,
        }),
      ));
    });
  }

  Future<Map<String, dynamic>> updateDeviceToken(
      String userId, String deviceToken) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      return _decode(await client.patch(
        Uri.parse('$serverUrl/api/users/$userId/device-token'),
        headers: _headers,
        body: jsonEncode({'deviceToken': deviceToken}),
      ));
    });
  }

  Future<Map<String, dynamic>> updateAvailability(
      String technicianId, bool available) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      return _decode(await client.patch(
        Uri.parse('$serverUrl/api/technicians/$technicianId/availability'),
        headers: _headers,
        body: jsonEncode({'available': available}),
      ));
    });
  }

  Future<Map<String, dynamic>> refreshRegistrationPayment(
      String technicianId) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      return _decode(await client.get(
        Uri.parse(
            '$serverUrl/api/technicians/$technicianId/registration-payment'),
        headers: _headers,
      ));
    });
  }

  Future<Map<String, dynamic>> requestRegistrationPayment(
    String technicianId, {
    required String payerPhone,
    required String operator,
  }) async {
    return _withNetworkErrors(() async {
      final client = await _client;
      return _decode(await client.post(
        Uri.parse(
            '$serverUrl/api/technicians/$technicianId/registration-payment'),
        headers: _headers,
        body: jsonEncode({
          'payerPhone': payerPhone,
          'operator': operator,
        }),
      ));
    });
  }

  Future<dynamic> _decodeAny(http.Response res) async {
    final dynamic body = _tryDecode(res.body);
    if (res.statusCode < 200 || res.statusCode >= 300) {
      final message = _errorMessage(body, res.statusCode);
      throw ApiException(
        message,
        res.statusCode,
        code: body is Map ? body['code']?.toString() : null,
      );
    }
    if (body == null && res.body.isNotEmpty) {
      throw Exception('Server returned an invalid response');
    }
    return body;
  }

  String _errorMessage(dynamic body, int statusCode) {
    if (body is Map) {
      final errors = body['errors'];
      if (errors is Map && errors.isNotEmpty) {
        for (final value in errors.values) {
          if (value is List && value.isNotEmpty) {
            return value.first.toString();
          }
          if (value != null) {
            return value.toString();
          }
        }
      }
      if (body['error'] != null) return body['error'].toString();
      if (body['message'] != null) return body['message'].toString();
    }

    return 'HTTP $statusCode';
  }

  dynamic _tryDecode(String body) {
    if (body.isEmpty) return null;
    try {
      return jsonDecode(body);
    } on FormatException {
      return null;
    }
  }

  Map<String, dynamic> _unwrapData(Map<String, dynamic> body) {
    final data = body['data'];
    if (data is Map<String, dynamic>) return data;
    if (data is Map) return Map<String, dynamic>.from(data);
    return body;
  }

  Future<T> _withNetworkErrors<T>(Future<T> Function() request) async {
    try {
      return await request();
    } on Exception catch (error) {
      _throwNetworkFailure(error);
    }
  }

  Never _throwNetworkFailure(Exception error) {
    if (error is ApiException) {
      throw error;
    }

    final message = error.toString().toLowerCase();
    if (error is http.ClientException ||
        message.contains('socketexception') ||
        message.contains('socketfailed') ||
        message.contains('connection closed') ||
        message.contains('connection reset') ||
        message.contains('clientexception') ||
        message.contains('clientconnection') ||
        message.contains('client connection closed') ||
        message.contains('closed before full header') ||
        message.contains('failed host lookup') ||
        message.contains('host lookup') ||
        message.contains('no address') ||
        message.contains('connection refused')) {
      throw const ApiException(
        'We could not reach the server. Please check your internet connection and try again.',
        0,
        code: 'connection_failure',
      );
    }

    throw error;
  }

  Future<Map<String, dynamic>> _decode(http.Response res) async {
    final body = await _decodeAny(res);
    return body is Map<String, dynamic>
        ? body
        : Map<String, dynamic>.from(body as Map);
  }
}
