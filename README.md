# Day by Design

Tracker d'habitudes sur une seule page : PHP 8 + MySQL, sans framework ni build.

## Contenu

| Fichier | Rôle |
|---|---|
| `index.php` | La page (et l'écran de connexion) |
| `api.php` | API JSON : lecture du mois, liste des habitudes, cocher/décocher, priorités, réussites, bilan du jour |
| `habits.json` | **Tes habitudes** (fichier privé, ignoré par git et bloqué au navigateur : pars de `habits.sample.json`) |
| `assets/content.js` | Citations et infos du jour |
| `assets/app.js` · `assets/style.css` | Logique et style de l'interface |
| `config.sample.php` | Modèle de configuration à copier en `config.php` |
| `schema.sql` | Tables MySQL (créées automatiquement à la première connexion) |

## Mise en ligne sur o2switch

1. **Sous-domaine** : cPanel → *Domaines* → crée par ex. `habits.tondomaine.fr`. Note le dossier racine créé (ex. `~/habits.tondomaine.fr`).
2. **HTTPS** : cPanel → *SSL/TLS Status* → lance AutoSSL pour ce sous-domaine (Let's Encrypt, gratuit).
3. **Base de données** : cPanel → *Bases de données MySQL* :
   - crée une base, ex. `daybydesign` (o2switch la préfixe : `identifiant_daybydesign`),
   - crée un utilisateur avec un mot de passe fort,
   - ajoute l'utilisateur à la base avec **tous les privilèges**.
4. **Fichiers** : envoie le contenu du dossier `day_by_design/` dans la racine du sous-domaine (FTP/FileZilla, ou *Gestionnaire de fichiers* → *Charger* le `.zip` puis *Extraire*). Pense aux fichiers cachés `.htaccess`.
5. **Config** : dans le gestionnaire de fichiers, copie `config.sample.php` en `config.php` et remplis `db_dsn`, `db_user` et `db_pass` avec les infos de l'étape 3.
6. **Mot de passe** : ouvre ton sous-domaine. Le site te demande de choisir un mot de passe et t'affiche une ligne `'password_hash' => '…'`. Colle-la dans `config.php`, enregistre, recharge : tu peux te connecter.

Les tables sont créées automatiquement à la première connexion. Tu peux aussi importer `schema.sql` dans phpMyAdmin.

Version PHP : 7.4 minimum, 8.2+ recommandé (cPanel → *Sélectionner une version de PHP*).

## Modifier le contenu

- **Habitudes** : copie `habits.sample.json` en `habits.json` (à la racine du site) puis modifie `categories`. Sans `habits.json`, le site affiche les habitudes d'exemple.
  - Ne change jamais l'`id` d'une habitude existante (c'est la clé en base). Pour en ajouter une, crée un nouvel `id` unique (minuscules, chiffres, `_`).
  - `"auto": "prio"` : se coche quand les 3 priorités sont écrites. `"auto": "win"` : se coche quand une réussite est notée.
  - `"weekly"` : objectifs suivis sur la semaine (lundi → dimanche).
  - `recap` : chiffres et piliers affichés en bas de page (facultatif).
  - Le fichier est en JSON strict : guillemets doubles, pas de virgule après le dernier élément, pas de commentaires. En cas d'erreur, la page l'indique.
- **Citations / infos** : ajoute des lignes dans `QUOTES` et `FACTS` (`assets/content.js`). La rotation suit le jour : une nouvelle citation et une nouvelle info chaque jour.
- Après modification d'un fichier CSS ou JS, incrémente le `?v=2` dans `index.php` pour forcer le rafraîchissement du cache.

## Fonctionnement

- Le **%** du jour = habitudes quotidiennes cochées / total. L'objectif social hebdomadaire est suivi à part, sur la semaine du lundi au dimanche.
- « Noter une réussite de la journée » se coche automatiquement dès qu'une réussite est notée.
- Clique un jour passé dans le calendrier pour le consulter ou le compléter après coup.
- **Série** : nombre de jours consécutifs à 70 % ou plus (constante `STREAK_MIN` dans `app.js`).

## Tester en local

```bash
cp config.sample.php config.php   # puis mets 'db_dsn' => 'sqlite:/chemin/vers/test.sqlite'
php -S 127.0.0.1:8000
```
