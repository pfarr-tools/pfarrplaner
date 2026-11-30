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

<template>
    <div class="comments-tab">
        <div
            v-for="(comment, key) in myService.comments"
            :key="key"
            class="alert alert-info"
        >
            <div class="row">
                <div class="col-11">
                    <p class="comment-header pull-left">
                        <span class="comment-author"
                            ><span class="mdi mdi-account" /> {{ comment.user.name }}</span
                        >
                        <span
                            v-if="comment.private"
                            class="mdi mdi-lock"
                            title="Dieser Kommentar ist nur für mich sichtbar."
                        /><br />
                        {{ moment(comment.created_at).locale('de').format('LLLL') }}
                    </p>
                </div>
                <div class="col-1 text-end">
                    <button
                        class="btn btn-sm btn-danger"
                        title="Kommentar löschen"
                        @click.prevent="deleteComment(comment.id, key)"
                    >
                        <span class="mdi mdi-delete" />
                    </button>
                </div>
            </div>
            <p class="comment-body">
                {{ comment.body }}
            </p>
        </div>
        <hr />
        <h3>Neuen Kommentar hinzufügen</h3>
        <FormCheck
            v-model="newComment.private"
            name="private"
            label="Dieser Kommentar soll nur für mich sichtbar sein"
        />
        <FormTextarea
            v-model="newComment.body"
            name="body"
            label="Kommentar"
        />
        <button
            class="btn btn-sm btn-secondary"
            @click.prevent="saveComment"
        >
            Kommentar speichern
        </button>
    </div>
</template>

<script>
import FormCheck from '../../Ui/forms/FormCheck.vue'
import FormTextarea from '../../Ui/forms/FormTextarea.vue'
const axios = window.axios

/**
 * @typedef {{
 *   id: number | string,
 *   user: { name: string, [key: string]: unknown },
 *   private?: boolean,
 *   created_at: string,
 *   body: string,
 *   [key: string]: unknown
 * }} CommentRecord
 */

/** @typedef {{ comments: CommentRecord[], id?: number | string, [key: string]: unknown }} ServiceRecord */

export default {
    name: 'CommentsTab',
    components: { FormTextarea, FormCheck },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
    },
    data() {
        const service = /** @type {ServiceRecord} */ (/** @type {unknown} */ (this.service))

        return {
            myService: service,
            newComment: {
                private: false,
                body: '',
                commentable_id: service.id,
                commentable_type: 'App\\Models\\Service',
            },
        }
    },
    methods: {
        saveComment() {
            if (!this.newComment.body.trim()) return
            axios
                .post(route('comment.store'), this.newComment, {
                    headers: { Accept: 'application/json' },
                })
                .then((response) => {
                    const comment = /** @type {CommentRecord} */ (
                        /** @type {unknown} */ (response.data)
                    )
                    this.myService.comments.push(comment)
                    this.newComment.body = ''
                    this.newComment.private = false
                })
        },
        /**
         * Remove a comment from the service after it was deleted on the server.
         *
         * @param {number | string} id Id of the comment.
         * @param {number | string} key Index of the comment in the list.
         */
        deleteComment(id, key) {
            if (!confirm('Willst du diesen Kommentar wirklich löschen?')) return
            axios.delete(route('comment.destroy', [id])).then(() => {
                this.myService.comments.splice(Number(key), 1)
            })
        },
    },
}
</script>

<style scoped>
.comment-header {
    font-size: 0.8em;
}
.comment-author {
    font-weight: bold;
}
.comment-body {
    margin-bottom: 0;
    white-space: pre-line;
}
</style>
