import 'package:flutter/material.dart';

class RegionStyle {
  final String name;
  final String element;
  final IconData icon;
  final Color color;
  final String oculus;

  const RegionStyle({
    required this.name,
    required this.element,
    required this.icon,
    required this.color,
    required this.oculus,
  });

  List<String> get includes => [
        'Semua Teleport Waypoint & Statue of The Seven',
        'Seluruh $oculus & puzzle wilayah',
        'Treasure Chest & World Quest pembuka area',
      ];
}

const regions = [
  RegionStyle(
    name: 'Mondstadt',
    element: 'Anemo',
    icon: Icons.air,
    color: Color(0xFF3FA796),
    oculus: 'Anemoculus',
  ),
  RegionStyle(
    name: 'Liyue',
    element: 'Geo',
    icon: Icons.landscape,
    color: Color(0xFFB8862B),
    oculus: 'Geoculus',
  ),
  RegionStyle(
    name: 'Inazuma',
    element: 'Electro',
    icon: Icons.bolt,
    color: Color(0xFF8457C9),
    oculus: 'Electroculus',
  ),
  RegionStyle(
    name: 'Sumeru',
    element: 'Dendro',
    icon: Icons.park,
    color: Color(0xFF4E9A3A),
    oculus: 'Dendroculus',
  ),
  RegionStyle(
    name: 'Fontaine',
    element: 'Hydro',
    icon: Icons.water_drop,
    color: Color(0xFF2F7FD1),
    oculus: 'Hydroculus',
  ),
  RegionStyle(
    name: 'Natlan',
    element: 'Pyro',
    icon: Icons.local_fire_department,
    color: Color(0xFFD9572B),
    oculus: 'Pyroculus',
  ),
  RegionStyle(
    name: 'Nod-Krai',
    element: 'Frost',
    icon: Icons.ac_unit,
    color: Color(0xFF5A8FB8),
    oculus: 'Oculus',
  ),
  RegionStyle(
    name: 'Snezhnaya',
    element: 'Cryo',
    icon: Icons.ac_unit,
    color: Color(0xFF4FA8C9),
    oculus: 'Cryoculus',
  ),
];

RegionStyle? regionOf(String packageName) {
  final lower = packageName.toLowerCase();
  for (final r in regions) {
    if (lower.contains(r.name.toLowerCase())) return r;
  }
  return null;
}

IconData packageIcon(String packageName) {
  final region = regionOf(packageName);
  if (region != null && packageName.contains('100%')) return region.icon;
  final lower = packageName.toLowerCase();
  if (lower.contains('abyss')) return Icons.layers;
  if (lower.contains('quest')) return Icons.menu_book;
  return Icons.auto_awesome;
}
