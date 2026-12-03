import 'package:intl/intl.dart';

String rupiah(int v) =>
    NumberFormat.currency(locale: 'id_ID', symbol: 'Rp ', decimalDigits: 0).format(v);

String estimasi(int hours) =>
    hours < 24 ? 'Est. $hours jam' : 'Est. ±${(hours / 24).ceil()} hari';

String rentangHari(int hours) {
  if (hours < 24) return '$hours Jam';
  final low = hours ~/ 24;
  final high = (hours / 24).ceil();
  return low == high ? '$low Hari' : '$low–$high Hari';
}

const _bulan = [
  'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
  'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
];

String tanggalSingkat(DateTime date, {DateTime? now}) {
  final today = now ?? DateTime.now();
  final d = DateTime(date.year, date.month, date.day);
  final t = DateTime(today.year, today.month, today.day);
  final diff = t.difference(d).inDays;
  if (diff == 0) return 'Hari Ini';
  if (diff == 1) return 'Kemarin';
  final day = date.day.toString().padLeft(2, '0');
  return '$day ${_bulan[date.month - 1]}';
}

String orderSingkat(String orderNo) {
  final parts = orderNo.split('-');
  return parts.length == 3 ? '${parts[0]}-${parts[2]}' : orderNo;
}
