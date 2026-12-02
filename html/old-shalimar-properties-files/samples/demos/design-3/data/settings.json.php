<?php http_response_code(404); exit; ?>
{
    "roles": {
        "developer": {
            "label": "Shalimar Group (official)",
            "mode": "live",
            "badge": "Official Shalimar",
            "system": false
        },
        "owner": {
            "label": "Shalimar Group customer (plot / file owner)",
            "mode": "live",
            "badge": "Verified Owner",
            "system": true
        },
        "agency": {
            "label": "Authorized realtor / agency",
            "mode": "live_logged",
            "badge": "Authorized Agency",
            "system": true
        },
        "public": {
            "label": "Other / third party",
            "mode": "review",
            "badge": "",
            "system": true
        }
    }
}