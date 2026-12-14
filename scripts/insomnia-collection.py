"""Gera a coleção do Insomnia (docs/insomnia.yaml) a partir da especificação OpenAPI (docs/openapi.yaml).

Roda num container descartável (make insomnia); o CI confere que o arquivo gerado está em dia.

Por que além do OpenAPI: importado direto, o OpenAPI dá às requisições o endereço do token do primeiro
esquema OAuth2 (o de produção), porque o OpenAPI não deixa o endereço do token variar por servidor. Aqui
cada ambiente do Insomnia (Produção e Local) traz o endereço da API e o do token, e a autenticação das
requisições usa as variáveis do ambiente escolhido.

Uso: python insomnia-collection.py docs/openapi.yaml docs/insomnia.yaml
"""

import json
import copy
import re
import sys
import unicodedata

import yaml

SPEC_PATH, OUTPUT_PATH = sys.argv[1], sys.argv[2]
spec = yaml.safe_load(open(SPEC_PATH, encoding="utf-8"))

# O primeiro servidor é o de produção; o segundo, o local.
PRODUCTION_URL, LOCAL_URL = (server["url"] for server in spec["servers"])
SCHEMES = spec["components"]["securitySchemes"]
TOKEN_URLS = {
    "Produção": SCHEMES["keycloak"]["flows"]["password"]["tokenUrl"],
    "Local": SCHEMES["keycloakLocal"]["flows"]["password"]["tokenUrl"],
}
CLIENT_ID = "travel-orders-api"

# Ambientes: o base traz o que vale nos dois; cada subambiente, o endereço da API e o do token.
environments = {
    "name": "Base Environment",
    "meta": {"id": "env_travel_orders_base"},
    "data": {
        "client_id": CLIENT_ID,
        "username": "solicitante1",
        "password": "solicitante1",
        "travel_order_id": spec["components"]["parameters"]["TravelOrderId"]["example"],
    },
    "subEnvironments": [
        {
            "name": "Produção",
            "meta": {"id": "env_travel_orders_producao", "sortKey": 1},
            "data": {"base_url": PRODUCTION_URL, "token_url": TOKEN_URLS["Produção"]},
            "color": "#7d69cb",
        },
        {
            "name": "Local",
            "meta": {"id": "env_travel_orders_local", "sortKey": 2},
            "data": {"base_url": LOCAL_URL, "token_url": TOKEN_URLS["Local"]},
            "color": "#59a210",
        },
    ],
}

# OAuth2 com o grant password: o Insomnia pede o token ao Keycloak do ambiente escolhido.
OAUTH2 = {
    "type": "oauth2",
    "grantType": "password",
    "accessTokenUrl": "{{ _.token_url }}",
    "clientId": "{{ _.client_id }}",
    "clientSecret": "",
    "username": "{{ _.username }}",
    "password": "{{ _.password }}",
    "scope": "",
    "credentialsInBody": True,
    "disabled": False,
}


def slug(text):
    ascii_text = unicodedata.normalize("NFKD", text).encode("ascii", "ignore").decode()
    snake = re.sub(r"(?<=[a-z0-9])(?=[A-Z])", "_", ascii_text)
    return re.sub(r"[^a-z0-9]+", "_", snake.lower()).strip("_")


def query_value(value):
    return value if isinstance(value, str) else json.dumps(value)


def request_item(path, method, operation, sort_key):
    url = "{{ _.base_url }}" + path.replace("{id}", "{{ _.travel_order_id }}")
    item = {
        "url": url,
        "name": operation["summary"],
        "meta": {
            "id": f"req_{slug(operation['operationId'])}",
            "sortKey": sort_key,
            "description": operation.get("description", "").strip(),
        },
        "method": method.upper(),
        "headers": [{"name": "Accept", "value": "application/json"}],
        "authentication": copy.deepcopy(OAUTH2) if operation.get("security", spec["security"]) else {"type": "none"},
    }

    parameters = [p for p in operation.get("parameters", []) if p["in"] == "query"]
    if parameters:
        # Os obrigatórios vêm ligados; os opcionais, desligados, com o valor de exemplo.
        item["parameters"] = [
            {
                "name": p["name"],
                "value": query_value(p["example"]),
                "description": p["description"].strip(),
                "disabled": not p.get("required", False),
            }
            for p in parameters
        ]

    body = operation.get("requestBody")
    if body:
        example = body["content"]["application/json"]["example"]
        item["body"] = {"mimeType": "application/json", "text": json.dumps(example, indent=2, ensure_ascii=False)}
        item["headers"].append({"name": "Content-Type", "value": "application/json"})

    return item


folders = {
    tag["name"]: {
        "name": tag["name"],
        "meta": {"id": f"fld_{slug(tag['name'])}", "sortKey": index, "description": tag["description"]},
        "children": [],
    }
    for index, tag in enumerate(spec["tags"], start=1)
}

# A rota de token é do Keycloak, não da API, por isso não está no OpenAPI. Entra na coleção só para documentar
# o pedido de token: as demais requisições já obtêm o token sozinhas pelo OAuth2 da aba Auth.
TOKEN_REQUEST_DESCRIPTION = """\
Pede o token de acesso ao Keycloak do ambiente escolhido, com o grant `password`. Esta rota é do Keycloak,
não da API de Pedidos de Viagem; está aqui só para documentar como o token é obtido.

As outras requisições da coleção não precisam dela: cada uma já pede o token sozinha, pelo OAuth2 da aba
Auth, com o usuário e a senha do Base Environment.

O `access_token` da resposta vai à API no cabeçalho `Authorization: Bearer <token>`. Ele vale 15 minutos em
produção e 1 hora no ambiente local. Usuários: `administrador`, `solicitante1` e `solicitante2`, com a
senha igual ao nome."""

authentication_folder = {
    "name": "Autenticação",
    "meta": {
        "id": "fld_autenticacao",
        "sortKey": 0,
        "description": "Como obter o token de acesso no Keycloak.",
    },
    "children": [
        {
            "url": "{{ _.token_url }}",
            "name": "Obter token (Keycloak)",
            "meta": {"id": "req_get_token", "sortKey": 1, "description": TOKEN_REQUEST_DESCRIPTION},
            "method": "POST",
            "body": {
                "mimeType": "application/x-www-form-urlencoded",
                "params": [
                    {"name": "grant_type", "value": "password"},
                    {"name": "client_id", "value": "{{ _.client_id }}"},
                    {"name": "username", "value": "{{ _.username }}"},
                    {"name": "password", "value": "{{ _.password }}"},
                ],
            },
            "headers": [
                {"name": "Content-Type", "value": "application/x-www-form-urlencoded"},
                {"name": "Accept", "value": "application/json"},
            ],
            "authentication": {"type": "none"},
        }
    ],
}

for path, path_item in spec["paths"].items():
    for method, operation in path_item.items():
        if method == "parameters":
            continue
        folder = folders[operation["tags"][0]]
        folder["children"].append(request_item(path, method, operation, len(folder["children"]) + 1))

collection = {
    "type": "collection.insomnia.rest/5.0",
    "schema_version": "5.1",
    "name": spec["info"]["title"],
    "meta": {
        "id": "wrk_travel_orders_api",
        "description": "Coleção gerada de docs/openapi.yaml por scripts/insomnia-collection.py.",
    },
    "collection": [authentication_folder, *folders.values()],
    "environments": environments,
}

header = (
    "# Coleção do Insomnia da API de Pedidos de Viagem, com os ambientes Produção e Local.\n"
    "# Gerada de docs/openapi.yaml por scripts/insomnia-collection.py (make insomnia): não edite à mão.\n"
)


class Dumper(yaml.SafeDumper):
    """Sem âncoras e com os textos de várias linhas em bloco literal, para o arquivo ficar legível."""

    def ignore_aliases(self, data):
        return True


def represent_str(dumper, value):
    style = "|" if "\n" in value else None
    return dumper.represent_scalar("tag:yaml.org,2002:str", value, style=style)


Dumper.add_representer(str, represent_str)

# O Insomnia só reconhece a coleção v5 se o arquivo começar com "type: ", então o comentário vem depois dessa linha.
document = yaml.dump(collection, Dumper=Dumper, allow_unicode=True, sort_keys=False, width=120)
type_line, rest = document.split("\n", 1)
with open(OUTPUT_PATH, "w", encoding="utf-8") as output:
    output.write(type_line + "\n" + header + rest)
