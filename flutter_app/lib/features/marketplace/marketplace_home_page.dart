import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../services/api_service.dart';
import '../../services/fcm_service.dart';
import '../../services/location_service.dart';

class MarketplaceHomePage extends StatefulWidget {
  final Map<String, dynamic> session;
  final Map<String, dynamic>? initialNotification;
  final VoidCallback onLogout;
  final Locale locale;
  final ValueChanged<Locale> onLocaleChanged;

  const MarketplaceHomePage({
    required this.session,
    this.initialNotification,
    required this.onLogout,
    required this.locale,
    required this.onLocaleChanged,
    super.key,
  });

  @override
  State<MarketplaceHomePage> createState() => _MarketplaceHomePageState();
}

class _MarketplaceHomePageState extends State<MarketplaceHomePage> {
  final ApiService _api = ApiService();
  final FcmService _fcm = FcmService();
  final ImagePicker _picker = ImagePicker();
  final TextEditingController _titleCtrl = TextEditingController();
  final TextEditingController _descriptionCtrl = TextEditingController();
  final TextEditingController _addressCtrl = TextEditingController();
  final TextEditingController _searchCtrl = TextEditingController();

  int _tab = 0;
  bool _loading = false;
  bool _bootstrapped = false;
  String _status = '';
  String _urgency = 'NORMAL';
  double? _latitude;
  double? _longitude;
  Map<String, dynamic>? _selectedService;
  Map<String, dynamic>? _openConversation;
  List<String> _attachmentPaths = [];
  List<dynamic> _categories = [];
  List<dynamic> _services = [];
  List<dynamic> _nearbyFundis = [];
  List<dynamic> _requests = [];
  List<dynamic> _leads = [];
  List<dynamic> _conversations = [];
  List<dynamic> _messages = [];
  List<dynamic> _favorites = [];
  Map<String, dynamic> _mobileConfig = {};

  Map<String, dynamic> get _user =>
      Map<String, dynamic>.from(widget.session['user'] as Map);

  Map<String, dynamic>? get _fundi {
    final value = widget.session['technician'];
    return value is Map ? Map<String, dynamic>.from(value) : null;
  }

  bool get _isFundi => _user['role'] == 'technician' && _fundi != null;

  String get _userId => _user['id'].toString();

  String? get _fundiId => _fundi?['id']?.toString();

  bool get _paymentsEnabled {
    final config = _mobileConfig['config'];
    final flags = config is Map ? config['featureFlags'] : null;
    if (flags is Map && flags['payments_enabled'] == false) {
      return false;
    }
    return true;
  }

  @override
  void initState() {
    super.initState();
    _saveDeviceToken();
    _bootstrap();
  }

  Future<void> _saveDeviceToken() async {
    final token = await _fcm.init((_) => _refreshAll(),
        onTokenRefresh: (token) => _api.updateDeviceToken(_userId, token));
    if (token != null && token.isNotEmpty) {
      await _api.updateDeviceToken(_userId, token);
    }
  }

  Future<void> _bootstrap() async {
    await _run(() async {
      _mobileConfig = await _api.mobileConfig();
      final categories = await _api.getMarketplaceCategories();
      final services = await _api.getMarketplaceServices();
      _categories = List<dynamic>.from(categories['categories'] ?? []);
      _services = List<dynamic>.from(services['services'] ?? []);
      if (_services.isNotEmpty) {
        _selectedService = Map<String, dynamic>.from(_services.first as Map);
      }
      _bootstrapped = true;
      await _refreshAll();
    }, loading: true);
  }

  Future<void> _refreshAll() async {
    if (!_bootstrapped) return;
    if (_isFundi) {
      await _loadFundiWork();
    } else {
      await _loadCustomerWork();
    }
    await _loadConversations();
  }

  Future<void> _loadCustomerWork() async {
    final requests =
        await _api.marketplaceRequests(customerId: _userId, activeOnly: false);
    final favorites = await _api.favoriteFundis(_userId);
    if (!mounted) return;
    setState(() {
      _requests = List<dynamic>.from(requests['requests'] ?? []);
      _favorites = List<dynamic>.from(favorites['favorites'] ?? []);
    });
  }

  Future<void> _loadFundiWork() async {
    final fundiId = _fundiId;
    if (fundiId == null) return;
    final leads = await _api.fundiLeads(fundiId);
    final jobs = await _api.marketplaceRequests(fundiId: fundiId);
    if (!mounted) return;
    setState(() {
      _leads = List<dynamic>.from(leads['leads'] ?? []);
      _requests = List<dynamic>.from(jobs['requests'] ?? []);
    });
  }

  Future<void> _loadConversations() async {
    final body = await _api.marketplaceConversations(
      userId: _isFundi ? null : _userId,
      fundiId: _isFundi ? _fundiId : null,
    );
    if (!mounted) return;
    setState(() {
      _conversations = List<dynamic>.from(body['conversations'] ?? []);
    });
  }

  Future<void> _loadConversationMessages(Map<String, dynamic> conversation) {
    return _run(() async {
      final body = await _api.marketplaceMessages(
        conversation['id'].toString(),
        userId: _isFundi ? null : _userId,
        fundiId: _isFundi ? _fundiId : null,
      );
      if (!mounted) return;
      setState(() {
        _openConversation = conversation;
        _messages = List<dynamic>.from(body['messages'] ?? []);
      });
      _showConversationSheet();
    });
  }

  Future<void> _findNearbyFundis() async {
    final service = _selectedService;
    if (service == null) return;
    await _ensureLocation();
    if (_latitude == null || _longitude == null) return;

    await _run(() async {
      final body = await _api.nearbyFundis(
        serviceId: service['id'].toString(),
        lat: _latitude!,
        lon: _longitude!,
        customerId: _userId,
        urgency: _urgency,
      );
      if (!mounted) return;
      setState(() {
        _nearbyFundis = List<dynamic>.from(body['fundis'] ?? []);
        _status = _nearbyFundis.isEmpty
            ? _t('No Fundi is currently available nearby.',
                'Hakuna fundi anayepatikana karibu kwa sasa.')
            : _t('Found ${_nearbyFundis.length} nearby Fundis.',
                'Mafundi ${_nearbyFundis.length} wamepatikana karibu.');
      });
    });
  }

  Future<void> _createRequest() async {
    final service = _selectedService;
    if (service == null) {
      _setStatus(_t('Choose a service first.', 'Chagua huduma kwanza.'));
      return;
    }
    if (_descriptionCtrl.text.trim().isEmpty) {
      _setStatus(_t('Describe the problem before submitting.',
          'Eleza tatizo kabla ya kutuma.'));
      return;
    }
    await _ensureLocation();
    if (_latitude == null || _longitude == null) return;

    await _run(() async {
      final body = await _api.createMarketplaceRequest({
        'customerId': _userId,
        'serviceId': service['id'],
        'title': _titleCtrl.text.trim().isEmpty
            ? service['name']
            : _titleCtrl.text.trim(),
        'description': _descriptionCtrl.text.trim(),
        'lat': _latitude,
        'lon': _longitude,
        'address': _addressCtrl.text.trim().isEmpty
            ? _t('Selected location', 'Eneo lililochaguliwa')
            : _addressCtrl.text.trim(),
        'urgency': _urgency,
      });
      final request = Map<String, dynamic>.from(body['request'] as Map);
      if (_attachmentPaths.isNotEmpty) {
        await _api.uploadRequestAttachments(
          requestId: request['id'].toString(),
          uploadedByRole: 'customer',
          userId: _userId,
          filePaths: _attachmentPaths,
        );
      }
      _titleCtrl.clear();
      _descriptionCtrl.clear();
      _attachmentPaths = [];
      _nearbyFundis = List<dynamic>.from(body['matchedFundis'] ?? []);
      _setStatus(_t(
        'Request ${request['requestNumber']} created. Waiting for quotes.',
        'Ombi ${request['requestNumber']} limetumwa. Subiri bei.',
      ));
      await _loadCustomerWork();
      if (mounted) setState(() => _tab = 1);
    }, loading: true);
  }

  Future<void> _pickAttachment() async {
    final photo = await _picker.pickImage(
      source: ImageSource.camera,
      imageQuality: 75,
      maxWidth: 1600,
    );
    if (photo == null) return;
    setState(() => _attachmentPaths = [..._attachmentPaths, photo.path]);
  }

  Future<void> _ensureLocation() async {
    if (_latitude != null && _longitude != null) return;
    _setStatus(_t('Getting location...', 'Inapata eneo...'));
    final position = await LocationService.getCurrentPosition();
    if (!mounted) return;
    if (position == null) {
      _setStatus(_t(
        'Location permission is needed to match nearby Fundis.',
        'Ruhusa ya eneo inahitajika kupata mafundi wa karibu.',
      ));
      return;
    }
    setState(() {
      _latitude = position.latitude;
      _longitude = position.longitude;
      _addressCtrl.text = _addressCtrl.text.trim().isEmpty
          ? _t('Current location', 'Eneo la sasa')
          : _addressCtrl.text;
    });
  }

  Future<void> _submitQuote(Map<String, dynamic> request) async {
    final laborCtrl = TextEditingController();
    final materialsCtrl = TextEditingController(text: '0');
    final transportCtrl = TextEditingController(text: '0');
    final descriptionCtrl = TextEditingController();
    final ok = await _formSheet(
      title: _t('Submit Quote', 'Tuma Bei'),
      children: [
        _moneyField(laborCtrl, _t('Labour', 'Kazi')),
        _moneyField(materialsCtrl, _t('Materials', 'Vifaa')),
        _moneyField(transportCtrl, _t('Transport', 'Usafiri')),
        TextField(
          controller: descriptionCtrl,
          decoration: InputDecoration(labelText: _t('Notes', 'Maelezo')),
          maxLines: 3,
        ),
      ],
      action: _t('Submit', 'Tuma'),
    );
    if (ok != true) return;

    await _run(() async {
      await _api.submitQuote(request['id'].toString(), {
        'fundiId': _fundiId,
        'laborAmount': int.tryParse(laborCtrl.text.trim()) ?? 0,
        'materialsAmount': int.tryParse(materialsCtrl.text.trim()) ?? 0,
        'transportAmount': int.tryParse(transportCtrl.text.trim()) ?? 0,
        'otherAmount': 0,
        'description': descriptionCtrl.text.trim(),
      });
      _setStatus(_t('Quote submitted.', 'Bei imetumwa.'));
      await _loadFundiWork();
    }, loading: true);
  }

  Future<void> _acceptQuote(Map<String, dynamic> quote) async {
    final confirmed = await _confirm(
      _t('Accept this quote?', 'Kubali bei hii?'),
      _formatMoney(quote['totalAmount'], quote['currency']),
    );
    if (confirmed != true) return;

    await _run(() async {
      await _api.acceptQuote(quote['id'].toString(), {'customerId': _userId});
      _setStatus(_t('Quote accepted.', 'Bei imekubaliwa.'));
      await _loadCustomerWork();
      await _loadConversations();
    }, loading: true);
  }

  Future<void> _updateJobStatus(Map<String, dynamic> request, String status) {
    return _run(() async {
      await _api.updateJobStatus(request['id'].toString(), {
        'status': status,
        'actorRole': _isFundi ? 'fundi' : 'customer',
        if (_isFundi) 'fundiId': _fundiId,
        if (!_isFundi) 'customerId': _userId,
      });
      _setStatus(_t('Job updated.', 'Kazi imesasishwa.'));
      await _refreshAll();
    }, loading: true);
  }

  Future<Map<String, String>?> _choosePaymentDetails() async {
    final emailCtrl =
        TextEditingController(text: _user['email']?.toString() ?? '');
    final phoneCtrl =
        TextEditingController(text: _user['phone']?.toString() ?? '');
    String method = 'CARD';
    String network = 'VODAFONE';

    final result = await showModalBottomSheet<Map<String, String>>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (sheetContext) => StatefulBuilder(
        builder: (context, setSheetState) => SafeArea(
          child: Padding(
            padding: EdgeInsets.fromLTRB(
              20,
              8,
              20,
              MediaQuery.of(context).viewInsets.bottom + 20,
            ),
            child: SingleChildScrollView(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    _t('Choose payment method', 'Chagua njia ya malipo'),
                    style: Theme.of(context).textTheme.titleLarge?.copyWith(
                          fontWeight: FontWeight.w700,
                        ),
                  ),
                  const SizedBox(height: 8),
                  Text(_t(
                    'Your payment is processed securely through Vigour Billing.',
                    'Malipo yako yatasindikwa kwa usalama kupitia Vigour Billing.',
                  )),
                  const SizedBox(height: 16),
                  SegmentedButton<String>(
                    segments: [
                      ButtonSegment(
                        value: 'CARD',
                        icon: const Icon(Icons.credit_card),
                        label: Text(_t('Card', 'Kadi')),
                      ),
                      ButtonSegment(
                        value: 'MOBILE_MONEY',
                        icon: const Icon(Icons.phone_android),
                        label: Text(_t('Mobile Money', 'Pesa kwa Simu')),
                      ),
                    ],
                    selected: {method},
                    onSelectionChanged: (values) => setSheetState(() {
                      method = values.first;
                    }),
                  ),
                  if (method == 'MOBILE_MONEY') ...[
                    const SizedBox(height: 14),
                    Text(
                      _t('Select your operator', 'Chagua mtandao wako'),
                      style: Theme.of(context).textTheme.titleSmall,
                    ),
                    const SizedBox(height: 8),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: [
                        ('VODAFONE', 'Vodacom M-Pesa'),
                        ('AIRTEL', 'Airtel Money'),
                        ('TIGO', 'Mixx by Yas'),
                        ('HALOPESA', 'HaloPesa'),
                      ]
                          .map((item) => ChoiceChip(
                                label: Text(item.$2),
                                selected: network == item.$1,
                                onSelected: (_) =>
                                    setSheetState(() => network = item.$1),
                              ))
                          .toList(),
                    ),
                    const SizedBox(height: 12),
                    TextField(
                      controller: phoneCtrl,
                      keyboardType: TextInputType.phone,
                      decoration: InputDecoration(
                        labelText: _t('Mobile number', 'Namba ya simu'),
                        hintText: '2557XXXXXXXX',
                        prefixIcon: const Icon(Icons.phone),
                      ),
                    ),
                  ],
                  const SizedBox(height: 12),
                  TextField(
                    controller: emailCtrl,
                    keyboardType: TextInputType.emailAddress,
                    decoration: InputDecoration(
                      labelText: _t(
                          'Email for payment receipt', 'Barua pepe ya risiti'),
                      prefixIcon: const Icon(Icons.email_outlined),
                    ),
                  ),
                  const SizedBox(height: 18),
                  FilledButton.icon(
                    onPressed: () {
                      final email = emailCtrl.text.trim();
                      final phone = _normalizeTanzaniaPhone(phoneCtrl.text);
                      if (!RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$')
                          .hasMatch(email)) {
                        ScaffoldMessenger.of(context).showSnackBar(SnackBar(
                          content: Text(_t('Enter a valid email address.',
                              'Weka barua pepe sahihi.')),
                        ));
                        return;
                      }
                      if (method == 'MOBILE_MONEY' && phone == null) {
                        ScaffoldMessenger.of(context).showSnackBar(SnackBar(
                          content: Text(_t(
                              'Enter a valid Tanzania mobile number.',
                              'Weka namba sahihi ya Tanzania.')),
                        ));
                        return;
                      }
                      Navigator.of(sheetContext).pop({
                        'paymentMethod': method,
                        'network': network,
                        'phoneNumber': phone ?? '',
                        'customerEmail': email,
                      });
                    },
                    icon: const Icon(Icons.lock_outline),
                    label: Text(_t('Continue securely', 'Endelea kwa usalama')),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );

    emailCtrl.dispose();
    phoneCtrl.dispose();
    return result;
  }

  String? _normalizeTanzaniaPhone(String value) {
    var phone = value.replaceAll(RegExp(r'[\s()+-]'), '');
    if (RegExp(r'^0[67]\d{8}$').hasMatch(phone)) {
      phone = '255${phone.substring(1)}';
    }
    return RegExp(r'^255[67]\d{8}$').hasMatch(phone) ? phone : null;
  }

  String _paymentStatus(Map<String, dynamic> request) =>
      (request['paymentStatus'] ?? 'UNPAID').toString().toUpperCase();

  bool _paymentIsOpen(String status) =>
      ['CREATED', 'PENDING', 'PROCESSING', 'UNKNOWN'].contains(status);

  bool _paymentIsTerminal(String status) =>
      ['PAID', 'REFUNDED', 'PARTIALLY_REFUNDED'].contains(status);

  Future<void> _checkPaymentStatus(Map<String, dynamic> request) async {
    final paymentId = request['paymentId']?.toString();
    if (paymentId == null || paymentId.isEmpty) return;

    await _run(() async {
      final body = await _api.paymentStatus(
        paymentId: paymentId,
        userId: _userId,
      );
      final payment = body['payment'] is Map
          ? Map<String, dynamic>.from(body['payment'] as Map)
          : <String, dynamic>{};
      final status = payment['status']?.toString().toUpperCase() ?? 'UNKNOWN';
      _setStatus(_t(
        'Payment status: $status.',
        'Hali ya malipo: $status.',
      ));
      await _loadCustomerWork();
    }, loading: true);
  }

  Future<void> _startPayment(Map<String, dynamic> request) async {
    final currentStatus = _paymentStatus(request);
    if (_paymentIsOpen(currentStatus)) {
      await _checkPaymentStatus(request);
      return;
    }
    if (_paymentIsTerminal(currentStatus)) {
      _setStatus(_t(
        'This payment is already $currentStatus.',
        'Malipo haya tayari ni $currentStatus.',
      ));
      return;
    }

    final quote = request['acceptedQuote'] is Map
        ? Map<String, dynamic>.from(request['acceptedQuote'] as Map)
        : <String, dynamic>{};
    if (!_paymentsEnabled) {
      _setStatus(_t(
        'Payments are not enabled right now.',
        'Malipo hayajawashwa kwa sasa.',
      ));
      return;
    }

    final selection = await _choosePaymentDetails();
    if (selection == null) return;

    await _run(() async {
      final body = await _api.initiatePayment({
        'userId': _userId,
        'fundiId': request['assignedFundiId'],
        'provider': 'central_billing',
        'idempotencyKey':
            'nt_payment_${request['id']}_${DateTime.now().microsecondsSinceEpoch}',
        ...selection,
        'purpose': 'SERVICE_PAYMENT',
        'payableType': 'service_request',
        'payableId': request['id'],
        // Laravel replaces this with the accepted quote amount server-side.
        'amount': quote['totalAmount'] ?? 1,
        'currency': quote['currency'] ?? 'TZS',
      });
      final payment = body['payment'] is Map
          ? Map<String, dynamic>.from(body['payment'] as Map)
          : <String, dynamic>{};
      final paymentId = payment['id']?.toString();
      final latest = paymentId == null
          ? payment
          : await _api.paymentStatus(paymentId: paymentId, userId: _userId);
      final latestPayment = latest['payment'] is Map
          ? Map<String, dynamic>.from(latest['payment'] as Map)
          : payment;
      final paymentStatus = latestPayment['status']?.toString() ?? 'PENDING';
      final checkoutUrl = latestPayment['checkoutUrl']?.toString() ??
          payment['checkoutUrl']?.toString() ??
          '';
      if (checkoutUrl.isNotEmpty) {
        final uri = Uri.tryParse(checkoutUrl);
        final approved = uri != null &&
            uri.scheme == 'https' &&
            (uri.host == 'flutterwave.com' ||
                uri.host.endsWith('.flutterwave.com'));
        if (approved) {
          await launchUrl(uri, mode: LaunchMode.externalApplication);
        }
      }
      _setStatus(_t(
        paymentStatus == 'PAID'
            ? 'Payment confirmed.'
            : paymentStatus == 'UNKNOWN'
                ? 'Payment status is unknown. Check the status before trying again.'
                : 'Payment started. Current status: $paymentStatus.',
        paymentStatus == 'PAID'
            ? 'Malipo yamethibitishwa.'
            : paymentStatus == 'UNKNOWN'
                ? 'Hali ya malipo haijulikani. Kagua hali kabla ya kujaribu tena.'
                : 'Malipo yameanza. Hali ya sasa: $paymentStatus.',
      ));
      await _loadCustomerWork();
    }, loading: true);
  }

  Future<void> _createReview(Map<String, dynamic> request) async {
    int rating = 5;
    final commentCtrl = TextEditingController();
    final ok = await _formSheet(
      title: _t('Rate Fundi', 'Mpe Fundi Alama'),
      children: [
        StatefulBuilder(
          builder: (context, setLocalState) => SegmentedButton<int>(
            segments: const [
              ButtonSegment(value: 1, label: Text('1')),
              ButtonSegment(value: 2, label: Text('2')),
              ButtonSegment(value: 3, label: Text('3')),
              ButtonSegment(value: 4, label: Text('4')),
              ButtonSegment(value: 5, label: Text('5')),
            ],
            selected: {rating},
            onSelectionChanged: (values) {
              setLocalState(() => rating = values.first);
            },
          ),
        ),
        TextField(
          controller: commentCtrl,
          decoration: InputDecoration(labelText: _t('Comment', 'Maoni')),
          maxLines: 3,
        ),
      ],
      action: _t('Submit Review', 'Tuma Tathmini'),
    );
    if (ok != true) return;

    await _run(() async {
      await _api.createReview({
        'serviceRequestId': request['id'],
        'customerId': _userId,
        'rating': rating,
        'comment': commentCtrl.text.trim(),
      });
      _setStatus(_t('Review submitted.', 'Tathmini imetumwa.'));
      await _loadCustomerWork();
    }, loading: true);
  }

  Future<void> _createDispute(Map<String, dynamic> request) async {
    final reasonCtrl = TextEditingController();
    final descriptionCtrl = TextEditingController();
    final ok = await _formSheet(
      title: _t('Report Problem', 'Ripoti Tatizo'),
      children: [
        TextField(
          controller: reasonCtrl,
          decoration: InputDecoration(labelText: _t('Reason', 'Sababu')),
        ),
        TextField(
          controller: descriptionCtrl,
          decoration: InputDecoration(labelText: _t('Details', 'Maelezo')),
          maxLines: 4,
        ),
      ],
      action: _t('Open Dispute', 'Fungua Mgogoro'),
    );
    if (ok != true) return;

    await _run(() async {
      await _api.createDispute({
        'serviceRequestId': request['id'],
        'openedBy': _userId,
        'reason': reasonCtrl.text.trim().isEmpty
            ? 'Customer reported a problem'
            : reasonCtrl.text.trim(),
        'description': descriptionCtrl.text.trim(),
      });
      _setStatus(_t('Dispute opened.', 'Mgogoro umefunguliwa.'));
      await _loadCustomerWork();
    }, loading: true);
  }

  Future<void> _saveFavorite(Map<String, dynamic> fundi) async {
    await _run(() async {
      await _api.saveFavoriteFundi(
        customerId: _userId,
        fundiId: fundi['id'].toString(),
      );
      await _loadCustomerWork();
      _setStatus(_t('Fundi saved.', 'Fundi amehifadhiwa.'));
    });
  }

  Future<void> _sendMessage(String text) async {
    final conversation = _openConversation;
    if (conversation == null || text.trim().isEmpty) return;
    await _api.sendMarketplaceMessage(conversation['id'].toString(), {
      'senderRole': _isFundi ? 'fundi' : 'customer',
      if (_isFundi) 'fundiId': _fundiId,
      if (!_isFundi) 'userId': _userId,
      'type': 'text',
      'body': text.trim(),
    });
    await _loadConversationMessages(conversation);
  }

  Future<void> _toggleAvailability(bool available) async {
    final fundiId = _fundiId;
    if (fundiId == null) return;
    await _run(() async {
      final response = await _api.updateAvailability(fundiId, available);
      final technician = response['technician'];
      if (technician is Map) {
        widget.session['technician'] = Map<String, dynamic>.from(technician);
      }
      await _loadFundiWork();
    }, loading: true);
  }

  Future<void> _run(Future<void> Function() work,
      {bool loading = false}) async {
    if (loading) setState(() => _loading = true);
    try {
      await work();
    } catch (error) {
      if (mounted) _setStatus(_friendlyError(error));
    } finally {
      if (mounted && loading) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final pages = _isFundi
        ? [
            _fundiHome(),
            _fundiLeads(),
            _requestsPage(),
            _messagesPage(),
            _profilePage()
          ]
        : [
            _customerHome(),
            _requestsPage(),
            _messagesPage(),
            _favoritesPage(),
            _profilePage()
          ];

    return Scaffold(
      appBar: AppBar(
        title: Text(_isFundi
            ? _t('Fundi Workspace', 'Kazi za Fundi')
            : 'Fundi Mkononi'),
        actions: [
          IconButton(
            tooltip: _t('Refresh', 'Sasisha'),
            icon: const Icon(Icons.refresh),
            onPressed: _refreshAll,
          ),
          IconButton(
            tooltip: _t('Language', 'Lugha'),
            icon: const Icon(Icons.language),
            onPressed: () => widget.onLocaleChanged(
              widget.locale.languageCode == 'sw'
                  ? const Locale('en')
                  : const Locale('sw'),
            ),
          ),
        ],
      ),
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: _refreshAll,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
            children: [
              if (_loading) const LinearProgressIndicator(minHeight: 3),
              if (_status.isNotEmpty) _statusBanner(),
              pages[_tab],
            ],
          ),
        ),
      ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _tab,
        onDestinationSelected: (index) => setState(() => _tab = index),
        destinations: _isFundi
            ? [
                NavigationDestination(
                  icon: const Icon(Icons.home_outlined),
                  label: _t('Home', 'Nyumbani'),
                ),
                NavigationDestination(
                  icon: const Icon(Icons.work_outline),
                  label: _t('Leads', 'Fursa'),
                ),
                NavigationDestination(
                  icon: const Icon(Icons.assignment_outlined),
                  label: _t('Jobs', 'Kazi'),
                ),
                NavigationDestination(
                  icon: const Icon(Icons.chat_bubble_outline),
                  label: _t('Messages', 'Ujumbe'),
                ),
                NavigationDestination(
                  icon: const Icon(Icons.person_outline),
                  label: _t('Profile', 'Wasifu'),
                ),
              ]
            : [
                NavigationDestination(
                  icon: const Icon(Icons.search),
                  label: _t('Home', 'Nyumbani'),
                ),
                NavigationDestination(
                  icon: const Icon(Icons.assignment_outlined),
                  label: _t('Requests', 'Maombi'),
                ),
                NavigationDestination(
                  icon: const Icon(Icons.chat_bubble_outline),
                  label: _t('Messages', 'Ujumbe'),
                ),
                NavigationDestination(
                  icon: const Icon(Icons.favorite_border),
                  label: _t('Favorites', 'Pendwa'),
                ),
                NavigationDestination(
                  icon: const Icon(Icons.person_outline),
                  label: _t('Profile', 'Wasifu'),
                ),
              ],
      ),
    );
  }

  Widget _customerHome() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _sectionTitle(
            _t('What service do you need?', 'Unahitaji huduma gani?')),
        _serviceSearch(),
        const SizedBox(height: 12),
        TextField(
          controller: _titleCtrl,
          decoration: InputDecoration(labelText: _t('Title', 'Kichwa')),
        ),
        const SizedBox(height: 12),
        TextField(
          controller: _descriptionCtrl,
          decoration: InputDecoration(
            labelText: _t('Describe the problem', 'Eleza tatizo'),
          ),
          maxLines: 4,
        ),
        const SizedBox(height: 12),
        TextField(
          controller: _addressCtrl,
          decoration: InputDecoration(
            labelText: _t('Address or landmark', 'Anwani au alama'),
            suffixIcon: IconButton(
              icon: const Icon(Icons.my_location),
              onPressed: _ensureLocation,
            ),
          ),
        ),
        const SizedBox(height: 12),
        SegmentedButton<String>(
          segments: [
            ButtonSegment(
                value: 'NORMAL', label: Text(_t('Normal', 'Kawaida'))),
            ButtonSegment(value: 'URGENT', label: Text(_t('Urgent', 'Haraka'))),
          ],
          selected: {_urgency},
          onSelectionChanged: (values) =>
              setState(() => _urgency = values.first),
        ),
        const SizedBox(height: 12),
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: [
            OutlinedButton.icon(
              onPressed: _pickAttachment,
              icon: const Icon(Icons.photo_camera_outlined),
              label: Text(_t('Add Photo', 'Ongeza Picha')),
            ),
            OutlinedButton.icon(
              onPressed: _findNearbyFundis,
              icon: const Icon(Icons.near_me_outlined),
              label: Text(_t('Preview Fundis', 'Angalia Mafundi')),
            ),
          ],
        ),
        if (_attachmentPaths.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: 8),
            child: Text(_t('${_attachmentPaths.length} attachment selected',
                'Picha ${_attachmentPaths.length} zimechaguliwa')),
          ),
        const SizedBox(height: 16),
        FilledButton.icon(
          onPressed: _loading ? null : _createRequest,
          icon: const Icon(Icons.send_outlined),
          label: Text(_t('Submit Request', 'Tuma Ombi')),
        ),
        const SizedBox(height: 20),
        if (_nearbyFundis.isNotEmpty) ...[
          _sectionTitle(_t('Nearby Fundis', 'Mafundi wa Karibu')),
          ..._nearbyFundis.map(
              (item) => _fundiCard(Map<String, dynamic>.from(item as Map))),
        ],
        _sectionTitle(_t('Recent Requests', 'Maombi ya Karibuni')),
        if (_requests.isEmpty)
          _empty(_t('No requests yet.', 'Hakuna maombi bado.')),
        ..._requests.take(3).map(
            (item) => _requestCard(Map<String, dynamic>.from(item as Map))),
      ],
    );
  }

  Widget _fundiHome() {
    final available = _truthy(_fundi?['available']);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _sectionTitle(_t('Today', 'Leo')),
        SwitchListTile(
          contentPadding: EdgeInsets.zero,
          title: Text(available
              ? _t('Online for jobs', 'Upo mtandaoni kwa kazi')
              : _t('Offline', 'Nje ya mtandao')),
          subtitle: Text(_t(
            'Laravel controls matching and eligibility.',
            'Laravel inadhibiti ulinganishaji na vigezo.',
          )),
          value: available,
          onChanged: _loading ? null : _toggleAvailability,
        ),
        _statsRow(),
        _sectionTitle(_t('New Leads', 'Fursa Mpya')),
        if (_leads.isEmpty)
          _empty(_t('No leads right now.', 'Hakuna fursa kwa sasa.')),
        ..._leads.take(4).map((item) {
          final lead = Map<String, dynamic>.from(item as Map);
          final request = Map<String, dynamic>.from(lead['request'] as Map);
          return _leadCard(request, lead);
        }),
      ],
    );
  }

  Widget _fundiLeads() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _sectionTitle(_t('Nearby Leads', 'Fursa za Karibu')),
        if (_leads.isEmpty)
          _empty(_t('No open leads.', 'Hakuna fursa zilizo wazi.')),
        ..._leads.map((item) {
          final lead = Map<String, dynamic>.from(item as Map);
          final request = Map<String, dynamic>.from(lead['request'] as Map);
          return _leadCard(request, lead);
        }),
      ],
    );
  }

  Widget _requestsPage() {
    final title = _isFundi ? _t('Jobs', 'Kazi') : _t('Requests', 'Maombi');
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _sectionTitle(title),
        if (_requests.isEmpty)
          _empty(_isFundi
              ? _t('No jobs yet.', 'Hakuna kazi bado.')
              : _t('No requests yet.', 'Hakuna maombi bado.')),
        ..._requests.map(
            (item) => _requestCard(Map<String, dynamic>.from(item as Map))),
      ],
    );
  }

  Widget _messagesPage() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _sectionTitle(_t('Messages', 'Ujumbe')),
        if (_conversations.isEmpty)
          _empty(_t('No conversations yet.', 'Hakuna mazungumzo bado.')),
        ..._conversations.map((item) {
          final conversation = Map<String, dynamic>.from(item as Map);
          final request = conversation['request'] is Map
              ? Map<String, dynamic>.from(conversation['request'] as Map)
              : <String, dynamic>{};
          return ListTile(
            contentPadding: EdgeInsets.zero,
            leading: const CircleAvatar(child: Icon(Icons.chat_bubble_outline)),
            title: Text(request['requestNumber']?.toString() ??
                _t('Marketplace conversation', 'Mazungumzo ya huduma')),
            subtitle: Text(request['title']?.toString() ?? ''),
            trailing: const Icon(Icons.chevron_right),
            onTap: () => _loadConversationMessages(conversation),
          );
        }),
      ],
    );
  }

  Widget _favoritesPage() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _sectionTitle(_t('Favorite Fundis', 'Mafundi Pendwa')),
        if (_favorites.isEmpty)
          _empty(_t('No favorites yet.', 'Hakuna mafundi pendwa bado.')),
        ..._favorites.map((item) {
          final favorite = Map<String, dynamic>.from(item as Map);
          final fundi = favorite['fundi'] is Map
              ? Map<String, dynamic>.from(favorite['fundi'] as Map)
              : <String, dynamic>{};
          return _fundiCard(fundi, showSave: false);
        }),
      ],
    );
  }

  Widget _profilePage() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _sectionTitle(_t('Profile', 'Wasifu')),
        ListTile(
          contentPadding: EdgeInsets.zero,
          leading: const CircleAvatar(child: Icon(Icons.person_outline)),
          title: Text(_user['name']?.toString() ?? ''),
          subtitle: Text('${_user['role']} | ${_user['phone'] ?? ''}'),
        ),
        if (_isFundi) ...[
          const Divider(),
          ListTile(
            contentPadding: EdgeInsets.zero,
            leading: const Icon(Icons.verified_outlined),
            title: Text(_t('Verification', 'Uthibitisho')),
            subtitle: Text(_fundi?['registrationReview'] is Map
                ? ((_fundi!['registrationReview'] as Map)['status']
                        ?.toString() ??
                    _fundi?['verificationStatus']?.toString() ??
                    'PENDING')
                : _fundi?['verificationStatus']?.toString() ?? 'PENDING'),
          ),
        ],
        const SizedBox(height: 12),
        OutlinedButton.icon(
          onPressed: widget.onLogout,
          icon: const Icon(Icons.logout),
          label: Text(_t('Logout', 'Ondoka')),
        ),
      ],
    );
  }

  Widget _serviceSearch() {
    final filtered = _services
        .where((item) {
          final service = Map<String, dynamic>.from(item as Map);
          final q = _searchCtrl.text.toLowerCase().trim();
          if (q.isEmpty) return true;
          return (service['name'] ?? '').toString().toLowerCase().contains(q) ||
              (service['nameSw'] ?? '').toString().toLowerCase().contains(q);
        })
        .take(8)
        .toList();

    return Column(
      children: [
        TextField(
          controller: _searchCtrl,
          decoration: InputDecoration(
            labelText: _t('Search services', 'Tafuta huduma'),
            prefixIcon: const Icon(Icons.search),
          ),
          onChanged: (_) => setState(() {}),
        ),
        const SizedBox(height: 10),
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: filtered.map((item) {
            final service = Map<String, dynamic>.from(item as Map);
            final selected = _selectedService?['id'] == service['id'];
            return ChoiceChip(
              selected: selected,
              label: Text(_localizedName(service)),
              onSelected: (_) => setState(() => _selectedService = service),
            );
          }).toList(),
        ),
        if (_categories.isNotEmpty) ...[
          const SizedBox(height: 10),
          SizedBox(
            height: 42,
            child: ListView.separated(
              scrollDirection: Axis.horizontal,
              itemCount: _categories.length,
              separatorBuilder: (_, __) => const SizedBox(width: 8),
              itemBuilder: (context, index) {
                final category =
                    Map<String, dynamic>.from(_categories[index] as Map);
                return Chip(label: Text(_localizedName(category)));
              },
            ),
          ),
        ],
      ],
    );
  }

  Widget _requestCard(Map<String, dynamic> request) {
    final quotes = request['quotes'] is List ? request['quotes'] as List : [];
    final assignedFundi = request['assignedFundi'] is Map
        ? Map<String, dynamic>.from(request['assignedFundi'] as Map)
        : null;
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    request['requestNumber']?.toString() ??
                        request['title']?.toString() ??
                        _t('Request', 'Ombi'),
                    style: const TextStyle(fontWeight: FontWeight.w800),
                  ),
                ),
                _statusChip(request['status']?.toString() ?? ''),
              ],
            ),
            const SizedBox(height: 6),
            Text(request['title']?.toString() ?? ''),
            if ((request['description'] ?? '').toString().isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(top: 6),
                child: Text(request['description'].toString()),
              ),
            if (assignedFundi != null)
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: Text(
                  '${_t('Selected Fundi', 'Fundi Aliyechaguliwa')}: ${assignedFundi['name']}',
                ),
              ),
            if (!_isFundi && _paymentStatus(request) != 'UNPAID')
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: Text(
                  '${_t('Payment', 'Malipo')}: ${_paymentStatus(request)}',
                  style: const TextStyle(fontWeight: FontWeight.w700),
                ),
              ),
            if (!_isFundi && quotes.isNotEmpty) ...[
              const Divider(height: 22),
              ...quotes.map((item) =>
                  _quoteTile(Map<String, dynamic>.from(item as Map), request)),
            ],
            const SizedBox(height: 10),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: _requestActions(request),
            ),
          ],
        ),
      ),
    );
  }

  Widget _quoteTile(Map<String, dynamic> quote, Map<String, dynamic> request) {
    final fundi = quote['fundi'] is Map
        ? Map<String, dynamic>.from(quote['fundi'] as Map)
        : <String, dynamic>{};
    final pending = quote['status'] == 'PENDING' &&
        ['OPEN', 'QUOTING'].contains(request['status']);
    return ListTile(
      contentPadding: EdgeInsets.zero,
      title:
          Text(fundi['name']?.toString() ?? _t('Fundi Quote', 'Bei ya Fundi')),
      subtitle: Text(quote['description']?.toString() ?? ''),
      trailing: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          Text(
            _formatMoney(quote['totalAmount'], quote['currency']),
            style: const TextStyle(fontWeight: FontWeight.w900),
          ),
          Text(quote['status']?.toString() ?? ''),
        ],
      ),
      onTap: pending ? () => _acceptQuote(quote) : null,
    );
  }

  List<Widget> _requestActions(Map<String, dynamic> request) {
    final status = request['status']?.toString() ?? '';
    if (_isFundi) {
      return switch (status) {
        'CONFIRMED' => [
            _actionButton(
                Icons.directions_walk,
                _t('Start Journey', 'Anza Safari'),
                () => _updateJobStatus(request, 'FUNDI_ON_THE_WAY'))
          ],
        'FUNDI_ON_THE_WAY' => [
            _actionButton(Icons.place_outlined, _t('Arrived', 'Nimefika'),
                () => _updateJobStatus(request, 'ARRIVED'))
          ],
        'ARRIVED' => [
            _actionButton(Icons.build_outlined, _t('Start Work', 'Anza Kazi'),
                () => _updateJobStatus(request, 'IN_PROGRESS'))
          ],
        'IN_PROGRESS' => [
            _actionButton(
                Icons.done_all,
                _t('Finish Work', 'Maliza Kazi'),
                () => _updateJobStatus(
                    request, 'AWAITING_COMPLETION_CONFIRMATION'))
          ],
        _ => [],
      };
    }

    return [
      if (request['conversationId'] != null)
        _actionButton(Icons.chat_bubble_outline, _t('Chat', 'Ujumbe'), () {
          final conversation = _conversations.firstWhere(
            (item) =>
                item is Map &&
                item['id']?.toString() == request['conversationId'].toString(),
            orElse: () => {'id': request['conversationId'], 'request': request},
          );
          _loadConversationMessages(
              Map<String, dynamic>.from(conversation as Map));
        }),
      if (status == 'AWAITING_COMPLETION_CONFIRMATION')
        _actionButton(
            Icons.check_circle_outline,
            _t('Confirm Done', 'Thibitisha'),
            () => _updateJobStatus(request, 'COMPLETED')),
      if (status == 'AWAITING_COMPLETION_CONFIRMATION')
        _actionButton(Icons.report_problem_outlined, _t('Problem', 'Tatizo'),
            () => _createDispute(request)),
      if (request['acceptedQuoteId'] != null &&
          _paymentsEnabled &&
          !_paymentIsTerminal(_paymentStatus(request)) &&
          !['COMPLETED', 'CANCELLED', 'DISPUTED'].contains(status))
        _actionButton(
          _paymentIsOpen(_paymentStatus(request))
              ? Icons.refresh_outlined
              : Icons.payments_outlined,
          _paymentIsOpen(_paymentStatus(request))
              ? _t('Check payment', 'Kagua malipo')
              : ['FAILED', 'EXPIRED'].contains(_paymentStatus(request))
                  ? _t('Retry payment', 'Jaribu tena')
                  : _t('Pay', 'Lipa'),
          () => _startPayment(request),
        ),
      if (status == 'COMPLETED')
        _actionButton(Icons.star_border, _t('Review', 'Tathmini'),
            () => _createReview(request)),
    ];
  }

  Widget _leadCard(Map<String, dynamic> request, Map<String, dynamic> lead) {
    final alreadyQuoted = lead['status'] == 'QUOTED' ||
        (request['quotes'] is List &&
            (request['quotes'] as List).any((item) =>
                item is Map && item['fundiId']?.toString() == _fundiId));
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    request['title']?.toString() ??
                        _t('Service request', 'Ombi'),
                    style: const TextStyle(fontWeight: FontWeight.w800),
                  ),
                ),
                Text('${lead['distanceKm'] ?? '-'} km'),
              ],
            ),
            const SizedBox(height: 6),
            Text(request['description']?.toString() ?? ''),
            const SizedBox(height: 10),
            FilledButton.icon(
              onPressed: alreadyQuoted ? null : () => _submitQuote(request),
              icon: const Icon(Icons.request_quote_outlined),
              label: Text(alreadyQuoted
                  ? _t('Quote Sent', 'Bei Imetumwa')
                  : _t('Submit Quote', 'Tuma Bei')),
            ),
          ],
        ),
      ),
    );
  }

  Widget _fundiCard(Map<String, dynamic> fundi, {bool showSave = true}) {
    return Card(
      child: ListTile(
        leading: CircleAvatar(
          child: Text((fundi['name']?.toString().isNotEmpty ?? false)
              ? fundi['name'].toString()[0]
              : 'F'),
        ),
        title: Text(fundi['name']?.toString() ?? _t('Fundi', 'Fundi')),
        subtitle: Text(
          '${_t('Rating', 'Alama')}: ${fundi['rating'] ?? '-'} | ${fundi['distanceKm'] ?? '-'} km',
        ),
        trailing: showSave
            ? IconButton(
                icon: const Icon(Icons.favorite_border),
                onPressed: () => _saveFavorite(fundi),
              )
            : null,
      ),
    );
  }

  Widget _statsRow() {
    final rating = _fundi?['rating'] ?? _fundi?['averageRating'] ?? '-';
    final completed =
        _fundi?['completedJobs'] ?? _fundi?['completed_jobs_count'] ?? 0;
    return Row(
      children: [
        Expanded(child: _metric(_t('Rating', 'Alama'), rating.toString())),
        const SizedBox(width: 8),
        Expanded(
            child: _metric(_t('Completed', 'Zilizokamilika'), '$completed')),
      ],
    );
  }

  Widget _metric(String label, String value) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: Colors.white,
        border: Border.all(color: const Color(0xFFDCE4E8)),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: const TextStyle(color: Color(0xFF60707C))),
          const SizedBox(height: 4),
          Text(value,
              style:
                  const TextStyle(fontSize: 20, fontWeight: FontWeight.w900)),
        ],
      ),
    );
  }

  Widget _statusBanner() {
    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: const Color(0xFFEFF6FF),
        border: Border.all(color: const Color(0xFFBFDBFE)),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Row(
        children: [
          const Icon(Icons.info_outline, color: Color(0xFF1D4ED8)),
          const SizedBox(width: 10),
          Expanded(child: Text(_status)),
        ],
      ),
    );
  }

  Widget _sectionTitle(String title) {
    return Padding(
      padding: const EdgeInsets.only(top: 10, bottom: 10),
      child: Text(
        title,
        style: Theme.of(context).textTheme.titleLarge?.copyWith(
              fontWeight: FontWeight.w900,
            ),
      ),
    );
  }

  Widget _empty(String text) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        color: Colors.white,
        border: Border.all(color: const Color(0xFFDCE4E8)),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Text(text, textAlign: TextAlign.center),
    );
  }

  Widget _statusChip(String status) {
    final color = switch (status) {
      'COMPLETED' => const Color(0xFF047857),
      'DISPUTED' => const Color(0xFFB45309),
      'CANCELLED' => const Color(0xFFB91C1C),
      'CONFIRMED' || 'IN_PROGRESS' => const Color(0xFF1D4ED8),
      _ => const Color(0xFF475569),
    };
    return Chip(
      label: Text(
        status.isEmpty ? '-' : status,
        style: TextStyle(color: color, fontWeight: FontWeight.w700),
      ),
      backgroundColor: color.withValues(alpha: .1),
    );
  }

  Widget _actionButton(IconData icon, String label, VoidCallback onPressed) {
    return OutlinedButton.icon(
      onPressed: _loading ? null : onPressed,
      icon: Icon(icon),
      label: Text(label),
    );
  }

  Widget _moneyField(TextEditingController controller, String label) {
    return TextField(
      controller: controller,
      keyboardType: TextInputType.number,
      decoration: InputDecoration(labelText: label),
    );
  }

  Future<bool?> _confirm(String title, String body) {
    return showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(title),
        content: Text(body),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: Text(_t('Cancel', 'Ghairi')),
          ),
          FilledButton(
            onPressed: () => Navigator.of(context).pop(true),
            child: Text(_t('Confirm', 'Thibitisha')),
          ),
        ],
      ),
    );
  }

  Future<bool?> _formSheet({
    required String title,
    required List<Widget> children,
    required String action,
  }) {
    return showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (context) => Padding(
        padding: EdgeInsets.only(
          left: 16,
          right: 16,
          top: 16,
          bottom: MediaQuery.viewInsetsOf(context).bottom + 16,
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(title, style: Theme.of(context).textTheme.titleLarge),
            const SizedBox(height: 12),
            ...children.expand((child) => [child, const SizedBox(height: 12)]),
            FilledButton(
              onPressed: () => Navigator.of(context).pop(true),
              child: Text(action),
            ),
          ],
        ),
      ),
    );
  }

  void _showConversationSheet() {
    final messageCtrl = TextEditingController();
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (context) => StatefulBuilder(
        builder: (context, setLocalState) => Padding(
          padding: EdgeInsets.only(
            left: 16,
            right: 16,
            top: 16,
            bottom: MediaQuery.viewInsetsOf(context).bottom + 16,
          ),
          child: SizedBox(
            height: MediaQuery.sizeOf(context).height * .72,
            child: Column(
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        _t('Conversation', 'Mazungumzo'),
                        style: Theme.of(context).textTheme.titleLarge,
                      ),
                    ),
                    IconButton(
                      icon: const Icon(Icons.close),
                      onPressed: () => Navigator.of(context).pop(),
                    ),
                  ],
                ),
                Expanded(
                  child: _messages.isEmpty
                      ? Center(
                          child: Text(
                              _t('No messages yet.', 'Hakuna ujumbe bado.')))
                      : ListView.builder(
                          itemCount: _messages.length,
                          itemBuilder: (context, index) {
                            final msg = Map<String, dynamic>.from(
                                _messages[index] as Map);
                            final mine = _isFundi
                                ? msg['senderRole'] == 'fundi'
                                : msg['senderRole'] == 'customer';
                            return Align(
                              alignment: mine
                                  ? Alignment.centerRight
                                  : Alignment.centerLeft,
                              child: Container(
                                margin: const EdgeInsets.symmetric(vertical: 4),
                                padding: const EdgeInsets.all(10),
                                constraints:
                                    const BoxConstraints(maxWidth: 280),
                                decoration: BoxDecoration(
                                  color: mine
                                      ? const Color(0xFFDCFCE7)
                                      : const Color(0xFFEFF6FF),
                                  borderRadius: BorderRadius.circular(8),
                                ),
                                child: Text(msg['body']?.toString() ?? ''),
                              ),
                            );
                          },
                        ),
                ),
                Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: messageCtrl,
                        decoration: InputDecoration(
                          hintText: _t('Message', 'Ujumbe'),
                        ),
                      ),
                    ),
                    IconButton(
                      icon: const Icon(Icons.send),
                      onPressed: () async {
                        final text = messageCtrl.text;
                        messageCtrl.clear();
                        await _sendMessage(text);
                        setLocalState(() {});
                      },
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  String _localizedName(Map<String, dynamic> item) {
    if (widget.locale.languageCode == 'sw' &&
        (item['nameSw'] ?? '').toString().isNotEmpty) {
      return item['nameSw'].toString();
    }
    return item['name']?.toString() ?? '';
  }

  String _formatMoney(dynamic amount, dynamic currency) {
    final value = int.tryParse(amount?.toString() ?? '') ?? 0;
    final digits = value.toString().replaceAllMapped(
          RegExp(r'(\d)(?=(\d{3})+(?!\d))'),
          (match) => '${match[1]},',
        );
    return '${currency ?? 'TZS'} $digits';
  }

  String _friendlyError(Object error) {
    if (error is ApiException) return error.message;
    return _t('Something went wrong. Please try again.',
        'Hitilafu imetokea. Jaribu tena.');
  }

  String _t(String en, String sw) =>
      widget.locale.languageCode == 'sw' ? sw : en;

  bool _truthy(dynamic value) => value == true || value == 1 || value == 'true';

  void _setStatus(String status) {
    if (!mounted) return;
    setState(() => _status = status);
  }

  @override
  void dispose() {
    _titleCtrl.dispose();
    _descriptionCtrl.dispose();
    _addressCtrl.dispose();
    _searchCtrl.dispose();
    super.dispose();
  }
}
