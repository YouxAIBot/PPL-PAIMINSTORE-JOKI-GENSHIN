import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/format.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_view.dart';
import '../../../core/widgets/ui.dart';
import '../data/leaderboard_repository.dart';

class LeaderboardScreen extends ConsumerStatefulWidget {
  const LeaderboardScreen({super.key});

  @override
  ConsumerState<LeaderboardScreen> createState() => _LeaderboardScreenState();
}

class _LeaderboardScreenState extends ConsumerState<LeaderboardScreen> {
  LeaderboardPeriod _period = LeaderboardPeriod.all;

  @override
  Widget build(BuildContext context) {
    final board = ref.watch(leaderboardProvider(_period));
    return Scaffold(
      appBar: const PageHeader(
        title: 'Leaderboard',
        subtitle: 'Total belanja dari pesanan selesai',
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(24, 20, 24, 8),
            child: PillTabs(
              labels: [for (final p in LeaderboardPeriod.values) p.label],
              index: _period.index,
              onChanged: (i) =>
                  setState(() => _period = LeaderboardPeriod.values[i]),
            ),
          ),
          Expanded(
            child: AsyncView(
              value: board,
              onRetry: () => ref.invalidate(leaderboardProvider(_period)),
              builder: (b) => RefreshIndicator(
                onRefresh: () async =>
                    ref.invalidate(leaderboardProvider(_period)),
                child: ListView(
                  padding: const EdgeInsets.fromLTRB(24, 8, 24, 24),
                  children: [
                    if (b.items.isEmpty)
                      const Padding(
                        padding: EdgeInsets.symmetric(vertical: 48),
                        child: Text(
                          'Belum ada pesanan selesai pada periode ini',
                          textAlign: TextAlign.center,
                          style: TextStyle(color: AppColors.textMuted),
                        ),
                      ),
                    for (final e in b.items) _EntryRow(entry: e),
                  ],
                ),
              ),
            ),
          ),
          _MyRank(me: board.asData?.value.me),
        ],
      ),
    );
  }
}

class _EntryRow extends StatelessWidget {
  final LeaderboardEntry entry;
  const _EntryRow({required this.entry});

  @override
  Widget build(BuildContext context) {
    final e = entry;
    final top = e.rank <= 3;
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: SurfaceCard(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
        borderColor: e.isMe ? AppColors.accent : null,
        child: Row(
          children: [
            CircleAvatar(
              radius: 20,
              backgroundColor: top ? AppColors.gold : Colors.white,
              child: Text(
                '${e.rank}',
                style: TextStyle(
                  fontWeight: FontWeight.w800,
                  color: top ? Colors.white : AppColors.textMuted,
                ),
              ),
            ),
            const SizedBox(width: 14),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    e.isMe ? '${e.name} (Kamu)' : e.name,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                      fontSize: 16,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    '${e.orderCount} order',
                    style: const TextStyle(color: AppColors.textMuted),
                  ),
                ],
              ),
            ),
            const SizedBox(width: 8),
            Text(
              rupiah(e.totalSpent),
              style: const TextStyle(
                fontWeight: FontWeight.w800,
                color: AppColors.accent,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _MyRank extends StatelessWidget {
  final LeaderboardEntry? me;
  const _MyRank({required this.me});

  @override
  Widget build(BuildContext context) {
    final m = me;
    return SafeArea(
      top: false,
      child: Container(
        width: double.infinity,
        padding: const EdgeInsets.fromLTRB(24, 14, 24, 14),
        decoration: const BoxDecoration(
          border: Border(top: BorderSide(color: AppColors.border)),
        ),
        child: Text(
          m == null
              ? 'Kamu belum masuk peringkat periode ini'
              : 'Peringkat kamu #${m.rank} • ${rupiah(m.totalSpent)}',
          textAlign: TextAlign.center,
          style: const TextStyle(fontWeight: FontWeight.w700),
        ),
      ),
    );
  }
}
