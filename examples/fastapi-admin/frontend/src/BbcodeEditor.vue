<script>
import 'sceditor/minified/sceditor.min.js'
import 'sceditor/minified/formats/bbcode.js'
import 'sceditor/minified/icons/monocons.js'
import 'sceditor/languages/ru.js'
import 'sceditor/minified/themes/defaultdark.min.css'
import contentStyle from './editor-content.css?url'

const sceditor = window.sceditor
const bbcode = sceditor.formats.bbcode

// SMF uses [list type=decimal] for numbered lists and [list] for bullet lists.
function listCommand(openingTag) {
  return function (caller, selected) {
    const items = selected.split(/\r?\n/).map(line => `[li]${line}[/li]`)
    this.insertText([openingTag, ...items, '[/list]'].join('\n'))
  }
}

const commands = {
  ...sceditor.commands,
  bulletlist: { ...sceditor.commands.bulletlist, txtExec: listCommand('[list]') },
  orderedlist: { ...sceditor.commands.orderedlist, txtExec: listCommand('[list type=decimal]') },
}

function formatList(element, content) {
  const type = element.style.listStyleType || (element.tagName === 'OL' ? 'decimal' : 'disc')
  const openingTag = /^[a-z-]+$/.test(type) && type !== 'disc' ? `[list type=${type}]` : '[list]'
  return `${openingTag}${content}[/list]`
}

bbcode.set('ul', { format: formatList })
bbcode.set('ol', { format: formatList })
bbcode.set('list', {
  html(token, attrs, content) {
    const type = /^[a-z-]+$/.test(attrs.type || '') ? attrs.type : 'disc'
    const tag = ['disc', 'circle', 'square', 'none'].includes(type) ? 'ul' : 'ol'
    return `<${tag} style="list-style-type:${type}">${content}</${tag}>`
  },
})
</script>

<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'

const props = defineProps({
  id: { type: String, required: true },
  label: { type: String, required: true },
  value: { type: String, required: true },
  language: { type: String, required: true },
  scheme: { type: String, required: true },
  accent: { type: String, required: true },
})

const host = ref(null)
const textarea = ref(null)
let editor
let sourceValue = props.value
let visualValue

onMounted(() => {
  sceditor.create(textarea.value, {
    format: 'bbcode',
    commands: {
      ...commands,
      source: { ...commands.source, exec: toggleSourceMode, txtExec: toggleSourceMode },
    },
    locale: props.language,
    style: contentStyle,
    icons: 'monocons',
    toolbar: 'bold,italic,underline,strike|left,center,right|bulletlist,orderedlist|quote,code|link,unlink,image|source',
    emoticonsEnabled: false,
    resizeEnabled: false,
    width: '100%',
    height: 245,
  })
  editor = sceditor.instance(textarea.value)
  if (!editor) return
  visualValue = editor.val()

  const source = host.value.querySelector('.sceditor-container textarea')
  textarea.value.removeAttribute('id')
  source.id = props.id
  source.setAttribute('aria-required', 'true')
  editor.getContentAreaContainer().title = props.label
  updateEditorTheme()
})

onBeforeUnmount(() => editor?.destroy())

function updateEditorTheme() {
  const root = editor?.getContentAreaContainer().contentDocument?.documentElement
  if (!root) return
  root.dataset.theme = props.scheme
  root.style.setProperty('--editor-accent', props.accent)
}

watch(() => [props.scheme, props.accent], updateEditorTheme)

function getValue() {
  if (!editor) return textarea.value.value
  const value = editor.val()
  // Keep the original BBCode if opening the visual editor normalized it.
  return !editor.sourceMode() && value === visualValue ? sourceValue : value
}

function toggleSourceMode() {
  if (editor.sourceMode()) {
    sourceValue = editor.val()
    editor.sourceMode(false)
    visualValue = editor.val()
  } else {
    const value = getValue()
    editor.sourceMode(true)
    if (editor.val() !== value) editor.val(value)
  }
  editor.focus()
}

defineExpose({ getValue })
</script>

<template>
  <div ref="host" class="bbcode-editor">
    <label :for="id">{{ label }}</label>
    <textarea :id="id" ref="textarea" :value="value" required rows="8"></textarea>
  </div>
</template>
