// Regles d'envoi des PDF cote navigateur (pur, sans DOM) : type, poids par fichier, nombre maximal.
// Utilise par resources/js/admin/pdf-thumbnail.js. Le serveur reste l'autorite : ces regles evitent
// seulement d'envoyer un formulaire voue a l'echec et expliquent le refus en rouge, tout de suite.

export function isPdf(file) {
    return file.type === "application/pdf" || /\.pdf$/i.test(file.name);
}

export function formatMo(bytes) {
    return (bytes / 1024 / 1024).toFixed(1).replace(/\.0$/, "").replace(".", ",");
}

// existingCount : fichiers deja retenus ; maxCount / maxFileBytes a 0 = pas de limite.
export function checkIncoming({ existingCount = 0, files, maxCount = 0, maxFileBytes = 0 }) {
    const accepted = [];
    const rejected = [];
    let count = existingCount;

    for (const file of files) {
        if (!isPdf(file)) {
            rejected.push({ name: file.name, reason: "type", size: file.size });
        } else if (maxFileBytes > 0 && file.size > maxFileBytes) {
            rejected.push({ name: file.name, reason: "taille", size: file.size });
        } else if (maxCount > 0 && count >= maxCount) {
            rejected.push({ name: file.name, reason: "nombre", size: file.size });
        } else {
            accepted.push(file);
            count += 1;
        }
    }

    return { accepted, rejected };
}

export function messageFor(rejection, { maxCount = 0, maxFileBytes = 0 }) {
    switch (rejection.reason) {
        case "type":
            return `${rejection.name} : refuse, ce n'est pas un fichier PDF.`;
        case "taille":
            return `${rejection.name} : refuse, ${formatMo(rejection.size)} Mo depasse la limite de ${formatMo(maxFileBytes)} Mo par fichier.`;
        case "nombre":
            return `${rejection.name} : refuse, la limite de ${maxCount} fichiers est atteinte.`;
        default:
            return `${rejection.name} : refuse.`;
    }
}