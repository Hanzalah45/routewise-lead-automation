// The interactive API page (Swagger UI). Bundled with the app, so nothing is loaded from another site.
import SwaggerUIBundle from 'swagger-ui-dist/swagger-ui-es-bundle.js';
import 'swagger-ui-dist/swagger-ui.css';

const root = document.getElementById('swagger');
if (root) {
    SwaggerUIBundle({
        domNode: root,
        url: root.dataset.spec,
        deepLinking: true,
        docExpansion: 'list',
        defaultModelsExpandDepth: 0,
        filter: true,
        tryItOutEnabled: true,
        persistAuthorization: false,   // a token is never kept in the browser
        validatorUrl: null,            // never send the description to an outside validator
    });
}
