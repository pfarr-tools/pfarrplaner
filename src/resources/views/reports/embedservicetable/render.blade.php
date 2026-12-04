<script nonce="{{ $cspNonce ?? '' }}" defer>
    document.addEventListener("DOMContentLoaded", function(event) {
        fetch({{ \Illuminate\Support\Js::from($url) }}).then((res) => {
            return res.text();
        }).then((data) => {
            document.getElementById('{{ $randomId }}').innerHTML = data;
        });
    });
</script>
<div id="{{ $randomId }}">Bitte warten, Daten werden geladen...</div>
