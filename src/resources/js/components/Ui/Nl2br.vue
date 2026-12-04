<!--
  - Pfarrplaner
  -
  - @package Pfarrplaner
  - @author Christoph Fischer <chris@toph.de>
  - @copyright (c) Christoph Fischer, https://christoph-fischer.org
  - @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
  - @link https://github.com/pfarr-tools/pfarrplaner
  - @version git: $Id$
  -
  -
  - Pfarrplaner is based on the Laravel framework (https://laravel.com).
  - This file may contain code created by Laravel's scaffolding functions.
  -
  - This program is free software: you can redistribute it and/or modify
  - it under the terms of the GNU General Public License as published by
  - the Free Software Foundation, either version 3 of the License, or
  - (at your option) any later version.
  -
  - This program is distributed in the hope that it will be useful,
  - but WITHOUT ANY WARRANTY; without even the implied warranty of
  - MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
  - GNU General Public License for more details.
  -
  - You should have received a copy of the GNU General Public License
  - along with this program.  If not, see <http://www.gnu.org/licenses/>.
  -->

<script>
import { h } from 'vue'

export default {
    name: 'Nl2br',
    props: {
        tag: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: 'span',
        },
        text: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
    },
    render() {
        const text = this.text ?? ''
        const lines = text.split('\n')
        /** @type {Array<import('vue').VNode | string>} */
        const children = []
        lines.forEach((line, i) => {
            if (i > 0) children.push(h('br'))
            children.push(line)
        })
        return h(this.tag ?? 'span', children)
    },
}
</script>
