<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin fermée — HelloBoard</title>
    <style>
        @import url('assets/fonts/plus-jakarta-sans.css');
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: #0f172a; margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1.5rem; box-sizing: border-box; }
        main { background: white; border-radius: 2rem; padding: 2.5rem; max-width: 34rem; line-height: 1.6; color: #334155; }
        h1 { color: #0f172a; font-size: 1.4rem; margin-top: 0; }
        code, pre { background: #f1f5f9; border-radius: .5rem; padding: .15rem .4rem; }
        pre { padding: 1rem; overflow-x: auto; }
    </style>
</head>
<body>
    <main>
        <h1>L'administration est fermée</h1>
        <p>Aucun mot de passe n'est défini. Pour l'ouvrir, ajoutez cette ligne dans le fichier <code>config/settings.json</code> sur le serveur, juste après la première accolade, puis rechargez la page :</p>
        <pre>"adminPassword": "votre mot de passe",</pre>
        <p>Si le fichier n'existe pas encore, créez-le avec ce contenu :</p>
        <pre>{"adminPassword": "votre mot de passe"}</pre>
        <p>HelloBoard n'en garde qu'une empreinte et l'efface du fichier dès la première visite.</p>
    </main>
</body>
</html>
