/* =========================================================
   EXEMPLE D'HABITUDES — copie ce fichier en assets/habits.js
   et remplace-le par les tiennes (habits.js est ignoré par git).
   ⚠️ L'"id" est la clé en base : ne le change plus une fois utilisé.
   auto: 'prio' → se coche quand les 3 priorités sont écrites
   auto: 'win'  → se coche quand une réussite est notée
   "weekly" → objectifs suivis sur la semaine (lundi → dimanche)
   ========================================================= */

window.CATEGORIES = [
  {
    id: 'morning', icon: '☀️', title: 'Matin',
    habits: [
      { id: 'wake_up',   label: 'Se lever à heure fixe' },
      { id: 'water',     label: "Boire un verre d'eau au réveil" },
      { id: 'top3',      label: 'Définir ses 3 priorités du jour', auto: 'prio' },
    ],
  },
  {
    id: 'health', icon: '🧘', title: 'Santé',
    habits: [
      { id: 'move',      label: '30 min de mouvement' },
      { id: 'sleep',     label: 'Dormir au moins 7 h' },
    ],
  },
  {
    id: 'mind', icon: '🌿', title: 'Mental',
    habits: [
      { id: 'win_noted', label: 'Noter une réussite de la journée', auto: 'win' },
      { id: 'outside',   label: 'Passer du temps dehors' },
    ],
    weekly: [
      { id: 'friends',   label: 'Voir des amis' },
    ],
  },
];

/* Récapitulatif affiché en bas de page (facultatif) */
window.RECAP = {
  stats: [
    { value: '7h00', label: 'Réveil cible' },
    { value: '7h',   label: 'Sommeil minimum' },
    { value: '3',    label: 'Priorités par jour' },
  ],
  pillars: ['Santé', 'Focus'],
};
