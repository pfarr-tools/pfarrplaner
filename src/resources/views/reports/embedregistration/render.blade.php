<script nonce="{{ $cspNonce ?? '' }}" defer>
    document.addEventListener("DOMContentLoaded", function(event) {
        var url = '{{ $url }}';
        fetch(url).then((res) => {
            return res.text();
        }).then((data) => {
            document.getElementById('{{ $randomId }}').innerHTML = data;
        });
    });
</script>
<div id="{{ $randomId }}">Bitte warten, Daten werden geladen...</div>
