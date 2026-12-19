import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/material.dart';

import 'shop.dart';

class Updates {
  Updates(this.api, this.open) : owner = api.identity.value!;
  final Api api;
  final int owner;
  final ValueChanged<int> open;
  final subscriptions = <StreamSubscription>[];
  WebSocket? socket;
  Timer? retry;
  bool closed = false;
  Future<void> registration = Future.value();
  void enqueue(String token) {
    registration = registration.then((_) => register(token));
  }

  bool get active => !closed && api.identity.value == owner;
  String get channel => 'private-customer.$owner';

  void dispose() {
    closed = true;
    retry?.cancel();
    socket?.close();
    for (final sub in subscriptions) {
      sub.cancel();
    }
  }

  Future<void> connect() async {
    const url = String.fromEnvironment('REVERB_URL');
    final uri = Uri.tryParse(url);
    if (!active ||
        uri == null ||
        !(uri.scheme == 'wss' ||
            (uri.scheme == 'ws' &&
                ['127.0.0.1', '10.0.2.2'].contains(uri.host)))) {
      return;
    }
    try {
      final ws = await WebSocket.connect(
        uri
            .replace(
              queryParameters: {
                'protocol': '7',
                'client': 'flutter',
                'version': '1',
              },
            )
            .toString(),
      ).timeout(const Duration(seconds: 12));
      socket = ws;
      if (!active) return;
      ws.pingInterval = const Duration(seconds: 25);
      await for (final frame in ws) {
        if (!active) break;
        final message = jsonDecode(frame as String) as Json;
        switch (message['event']) {
          case 'pusher:connection_established':
            final id = jsonDecode(message['data'])['socket_id'];
            final signed = await api.request(
              'me/broadcasting/auth',
              body: {'channel_name': channel, 'socket_id': id},
            );
            if (!active) return;
            ws.add(
              jsonEncode({
                'event': 'pusher:subscribe',
                'data': {'channel': channel, 'auth': signed['auth']},
              }),
            );
          case 'pusher:ping':
            ws.add(jsonEncode({'event': 'pusher:pong', 'data': {}}));
          case 'pusher:error':
            return;
          case 'pusher_internal:subscription_succeeded':
          case 'inbox.changed':
            if (message['channel'] == channel) api.updates.value++;
        }
      }
    } catch (_) {
      // Polling tetap berjalan ketika Reverb tidak terjangkau.
    } finally {
      socket?.close();
      if (active) retry = Timer(const Duration(seconds: 12), connect);
    }
  }

  Future<void> push() async {
    const options = FirebaseOptions(
      apiKey: String.fromEnvironment('FIREBASE_API_KEY'),
      appId: String.fromEnvironment('FIREBASE_APP_ID'),
      messagingSenderId: String.fromEnvironment('FIREBASE_SENDER_ID'),
      projectId: String.fromEnvironment('FIREBASE_PROJECT_ID'),
    );
    if (options.appId.isEmpty || !active) return;
    try {
      await Firebase.initializeApp(options: options);
      if (!active) return;
      final messaging = FirebaseMessaging.instance;
      void tapped(RemoteMessage message) {
        final id = int.tryParse(message.data['alert_id'] ?? '');
        if (active && id != null) open(id);
      }

      subscriptions.add(FirebaseMessaging.onMessageOpenedApp.listen(tapped));
      subscriptions.add(
        FirebaseMessaging.onMessage.listen((_) {
          if (active) api.updates.value++;
        }),
      );
      final initial = await messaging.getInitialMessage();
      if (initial != null) tapped(initial);
      if (!active) return;
      final permission = await messaging.requestPermission();
      if (!active ||
          permission.authorizationStatus != AuthorizationStatus.authorized) {
        return;
      }
      subscriptions.add(
        messaging.onTokenRefresh.listen(
          enqueue,
          onError: (_) {
            if (active) api.pushError.value = true;
          },
        ),
      );
      final token = await messaging.getToken();
      if (token != null) enqueue(token);
    } catch (_) {
      if (active) api.pushError.value = true;
    }
  }

  Future<void> register(String token) async {
    if (!active) return;
    try {
      final key = 'device:$endpoint:$owner';
      final previous = await storage.read(key: key);
      if (!active) return;
      final result = await api.request(
        'me/devices',
        body: {'token': token, 'platform': 'android'},
      );
      if (!active) return;
      final current = result['device']['id'].toString();
      if (previous != null && previous != current) {
        try {
          await api.request('me/devices/$previous', method: 'DELETE');
        } on Problem catch (e) {
          if (e.status != 404) rethrow;
        }
      }
      if (active) {
        await storage.write(key: key, value: current);
        api.pushError.value = false;
      }
    } catch (_) {
      if (active) api.pushError.value = true;
    }
  }
}
